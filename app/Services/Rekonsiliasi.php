<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\BankReconciliation;
use App\Models\BankStatementLine;
use App\Models\Jenis;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mencocokkan baris jurnal sebuah rekening dengan rekening korannya. Jurnal tidak pernah diubah.
 * Saldo rekening koran harus sama dengan jumlah semua baris buku yang pernah dicocokkan.
 */
class Rekonsiliasi
{
    public function __construct(private Pembukuan $buku, private FormulirDokumen $formulir, private ProsesDokumen $proses) {}

    public function buat(int $akun, string $tanggal, int $saldo, User $oleh): BankReconciliation
    {
        return DB::transaction(function () use ($akun, $tanggal, $saldo, $oleh) {
            $this->buku->kunci();
            $terakhir = BankReconciliation::where('account_id', $akun)->orderByDesc('date')->first();
            if ($terakhir?->isOpen()) {
                $this->tolak('Rekonsiliasi '.$terakhir->date->format('d/m/Y').' untuk rekening ini belum selesai.', 'date');
            }
            if ($terakhir && $tanggal <= $terakhir->date->toDateString()) {
                $this->tolak('Tanggal harus sesudah rekonsiliasi terakhir, '.$terakhir->date->format('d/m/Y').'.', 'date');
            }
            $r = BankReconciliation::create(['account_id' => $akun, 'date' => $tanggal, 'ending_balance' => $saldo, 'created_by' => $oleh->id]);
            if (! $terakhir) {
                // Saldo awal pembukuan sudah pasti ada di rekening, jadi langsung dianggap cocok.
                foreach ($this->belumCocok($r)->where('jenis', Jenis::SaldoAwal->value) as $b) {
                    $this->kelompokkan($r, [$b->id], []);
                }
            }

            return $r;
        });
    }

    // ---------------------------------------------------------------- isi halaman

    /** Baris buku rekening ini sampai tanggalnya, masuk positif. */
    private function barisBuku(BankReconciliation $r): Builder
    {
        return DB::table('journal_lines as l')->join('journals as j', 'j.id', '=', 'l.journal_id')->where('l.account_id', $r->account_id)->where('j.date', '<=', $r->date->toDateString())
            ->orderBy('j.date')->orderBy('l.id')
            ->selectRaw('l.id, j.date, j.number, COALESCE(NULLIF(l.memo, \'\'), j.memo) as memo, j.source_type as jenis, j.source_id, CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED) as amount');
    }

    /**
     * Baris buku yang belum ada di rekening koran sampai rekonsiliasi ini.
     * Dokumen batal yang belum pernah cocok dilewati bersama baliknya, karena jumlahnya nol.
     */
    public function belumCocok(BankReconciliation $r): Collection
    {
        $cocok = fn (Builder $q, string $l) => $q->from('bank_match_lines as c')->join('bank_matches as m', 'm.id', '=', 'c.bank_match_id')->join('bank_reconciliations as b', 'b.id', '=', 'm.bank_reconciliation_id')
            ->whereColumn('c.journal_line_id', "$l.id")->where('b.date', '<=', $r->date->toDateString());

        return $this->barisBuku($r)->whereNotExists(fn ($q) => $cocok($q, 'l'))
            ->whereNotExists(fn ($q) => $q->from('journals as p')->join('journal_lines as pl', 'pl.journal_id', '=', 'p.id')->where('pl.account_id', $r->account_id)
                ->where(fn ($q) => $q->whereColumn('p.reverses_id', 'j.id')->orWhereColumn('p.id', 'j.reverses_id'))
                ->where('p.date', '<=', $r->date->toDateString())->whereNotExists(fn ($q) => $cocok($q, 'pl')))
            ->get()->each(fn ($b) => $b->amount = (int) $b->amount);
    }

    /** Jumlah semua baris buku yang sudah cocok sampai rekonsiliasi ini. */
    public function jumlahCocok(BankReconciliation $r): int
    {
        return (int) DB::table('bank_match_lines as c')->join('bank_matches as m', 'm.id', '=', 'c.bank_match_id')->join('bank_reconciliations as b', 'b.id', '=', 'm.bank_reconciliation_id')->join('journal_lines as l', 'l.id', '=', 'c.journal_line_id')
            ->where('b.account_id', $r->account_id)->where('b.date', '<=', $r->date->toDateString())->sum(DB::raw('CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)'));
    }

    /** @return Collection<int, object{id: int, buku: Collection, bank: Collection}> kelompok yang cocok di rekonsiliasi ini */
    public function kelompok(BankReconciliation $r): Collection
    {
        $buku = $this->barisBuku($r)->join('bank_match_lines as c', 'c.journal_line_id', '=', 'l.id')->join('bank_matches as m', 'm.id', '=', 'c.bank_match_id')->where('m.bank_reconciliation_id', $r->id)
            ->addSelect('m.id as kelompok')->get()->each(fn ($b) => $b->amount = (int) $b->amount)->groupBy('kelompok');
        $bank = $r->statementLines()->whereNotNull('bank_match_id')->get()->groupBy('bank_match_id');

        return $buku->map(fn ($isi, $id) => (object) ['id' => $id, 'buku' => $isi, 'bank' => $bank[$id] ?? collect()])->values();
    }

    /** Saldo rekening di buku pada tanggal rekonsiliasi. */
    public function saldoBuku(BankReconciliation $r): int
    {
        return (int) DB::table('journal_lines as l')->join('journals as j', 'j.id', '=', 'l.journal_id')->where('l.account_id', $r->account_id)->where('j.date', '<=', $r->date->toDateString())
            ->sum(DB::raw('CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)'));
    }

    // ---------------------------------------------------------------- mencocokkan

    /**
     * Simpan mutasi dari berkas, menggantikan unggahan sebelumnya, lalu cocokkan yang jelas.
     *
     * @return array{masuk: int, cocok: int, luar: int}
     */
    public function impor(BankReconciliation $r, array $baris): array
    {
        return $this->ubah($r, function () use ($r, $baris) {
            $sebelum = BankReconciliation::where('account_id', $r->account_id)->where('date', '<', $r->date->toDateString())->max('date');
            $dalam = array_filter($baris, fn ($b) => $b['date'] <= $r->date->toDateString() && ($sebelum === null || $b['date'] > substr($sebelum, 0, 10)));
            if ($dalam === []) {
                $this->tolak('Semua tanggal di berkas ini berada di luar rekonsiliasi '.($sebelum ? 'sesudah '.CarbonImmutable::parse($sebelum)->format('d/m/Y').' ' : '').'sampai '.$r->date->format('d/m/Y').'.', 'berkas');
            }
            $this->hapusMutasi($r);
            foreach (array_chunk(array_map(fn ($b) => $b + ['bank_reconciliation_id' => $r->id], $dalam), 500) as $potongan) {
                BankStatementLine::insert($potongan);
            }

            return ['masuk' => count($dalam), 'cocok' => $this->cocokkanOtomatis($r), 'luar' => count($baris) - count($dalam)];
        });
    }

    public function buangMutasi(BankReconciliation $r): void
    {
        $this->ubah($r, fn () => $this->hapusMutasi($r));
    }

    private function hapusMutasi(BankReconciliation $r): void
    {
        DB::table('bank_matches')->whereIn('id', $r->statementLines()->reorder()->whereNotNull('bank_match_id')->pluck('bank_match_id'))->delete();
        $r->statementLines()->reorder()->delete();
    }

    public function otomatis(BankReconciliation $r): int
    {
        return $this->ubah($r, fn () => $this->cocokkanOtomatis($r));
    }

    /** Jumlah sama dan tanggal paling dekat, paling jauh 7 hari. */
    private function cocokkanOtomatis(BankReconciliation $r): int
    {
        $buku = $this->belumCocok($r)->groupBy('amount')->map(fn ($b) => $b->keyBy('id'));
        $pasangan = [];
        foreach ($r->statementLines()->whereNull('bank_match_id')->get() as $m) {
            foreach ($buku[$m->amount] ?? [] as $b) {
                $hari = (int) abs($m->date->diffInDays(CarbonImmutable::parse($b->date)));
                if ($hari <= 7) {
                    $pasangan[] = [$hari, $m->id, $b->id];
                }
            }
        }
        sort($pasangan);
        $terpakai = [];
        $jumlah = 0;
        foreach ($pasangan as [, $m, $b]) {
            if (! isset($terpakai["m$m"]) && ! isset($terpakai["b$b"])) {
                $terpakai["m$m"] = $terpakai["b$b"] = true;
                $this->kelompokkan($r, [$b], [$m]);
                $jumlah++;
            }
        }

        return $jumlah;
    }

    /** @param  array<int, int>  $buku  id baris jurnal  @param  array<int, int>  $bank  id mutasi bank */
    public function cocokkan(BankReconciliation $r, array $buku, array $bank): void
    {
        $this->ubah($r, function () use ($r, $buku, $bank) {
            $b = $this->belumCocok($r)->whereIn('id', $buku);
            $m = $r->statementLines()->whereNull('bank_match_id')->whereIn('id', $bank)->get();
            if ($b->count() !== count($buku) || $m->count() !== count($bank)) {
                $this->tolak('Pilihannya sudah berubah. Muat ulang halaman, lalu pilih lagi.');
            }
            if ($buku === []) {
                $this->tolak('Pilih minimal satu catatan di buku.');
            }
            if ($bank === []) {
                foreach ($buku as $id) { // tanpa mutasi bank, masing-masing bisa dilepas sendiri
                    $this->kelompokkan($r, [$id], []);
                }

                return;
            }
            $selisih = (int) $b->sum('amount') - (int) $m->sum('amount');
            if ($selisih !== 0) {
                $this->tolak('Jumlah yang dipilih belum sama. Selisihnya '.rupiah(abs($selisih)).'.');
            }
            $this->kelompokkan($r, $buku, $bank);
        });
    }

    private function kelompokkan(BankReconciliation $r, array $buku, array $bank): void
    {
        $id = DB::table('bank_matches')->insertGetId(['bank_reconciliation_id' => $r->id]);
        DB::table('bank_match_lines')->insert(array_map(fn ($b) => ['journal_line_id' => $b, 'bank_match_id' => $id], array_values($buku)));
        BankStatementLine::whereIn('id', $bank)->update(['bank_match_id' => $id]);
    }

    public function lepas(BankReconciliation $r, int $kelompok): void
    {
        $this->ubah($r, fn () => DB::table('bank_matches')->where('bank_reconciliation_id', $r->id)->where('id', $kelompok)->delete());
    }

    /** Mutasi bank yang belum ada di buku dicatat sebagai kas masuk atau keluar, lalu langsung cocok. */
    public function catat(BankReconciliation $r, int $mutasi, array $isi, User $oleh): string
    {
        return $this->ubah($r, function () use ($r, $mutasi, $isi, $oleh) {
            $m = $r->statementLines()->whereNull('bank_match_id')->find($mutasi) ?? $this->tolak('Mutasi ini sudah dicocokkan.');
            $kas = $this->formulir->simpan(Jenis::Kas, Request::create('/', 'POST', [
                'date' => $m->date->toDateString(), 'direction' => $m->amount > 0 ? 'in' : 'out', 'cash_account_id' => $r->account_id, 'memo' => $isi['memo'] ?? null,
                'lines' => [['account_id' => $isi['account_id'] ?? null, 'amount' => abs($m->amount)]],
            ]), $oleh);
            $this->proses->berlakukan($kas, $oleh);
            $baris = $kas->journals()->first()->lines()->where('account_id', $r->account_id)->pluck('id')->all();
            $this->kelompokkan($r, $baris, [$m->id]);

            return $kas->refresh()->number;
        });
    }

    // ---------------------------------------------------------------- status

    public function selesaikan(BankReconciliation $r, User $oleh): void
    {
        $this->ubah($r, function () use ($r, $oleh) {
            $selisih = $r->ending_balance - $this->jumlahCocok($r);
            if ($selisih !== 0) {
                $this->tolak('Masih ada selisih '.rupiah(abs($selisih)).'.');
            }
            if ($sisa = $r->statementLines()->whereNull('bank_match_id')->count()) {
                $this->tolak("Masih ada $sisa mutasi bank yang belum dicocokkan.");
            }
            $r->withoutEvents(fn () => $r->update(['finished_at' => now(), 'finished_by' => $oleh->id]));
            ActivityLog::tulis('diselesaikan', $r);
        });
    }

    public function buka(BankReconciliation $r): void
    {
        DB::transaction(function () use ($r) {
            $this->buku->kunci();
            $r->refresh();
            if (! $r->isLatest()) {
                $this->tolak('Hanya rekonsiliasi terakhir yang bisa dibuka lagi.');
            }
            $r->withoutEvents(fn () => $r->update(['finished_at' => null, 'finished_by' => null]));
            ActivityLog::tulis('dibuka lagi', $r);
        });
    }

    public function hapus(BankReconciliation $r): void
    {
        $this->ubah($r, fn () => $r->delete());
    }

    /** @template T @param callable(): T $kerja @return T */
    private function ubah(BankReconciliation $r, callable $kerja): mixed
    {
        return DB::transaction(function () use ($r, $kerja) {
            $this->buku->kunci();
            $r->refresh();
            if (! $r->isOpen()) {
                $this->tolak('Rekonsiliasi ini sudah selesai. Buka lagi dulu untuk mengubahnya.');
            }

            return $kerja();
        });
    }

    /** Untuk pemeriksaan malam. @return array<int, string> */
    public static function periksa(): array
    {
        $masalah = [];
        foreach (BankReconciliation::with('account')->whereNotNull('finished_at')->get() as $r) {
            if (app(self::class)->jumlahCocok($r) !== $r->ending_balance) {
                $masalah[] = "{$r->namaLog()} sudah selesai tetapi jumlahnya tidak sama dengan saldo rekening koran.";
            }
        }
        $salah = DB::table('bank_match_lines as c')->join('bank_matches as m', 'm.id', '=', 'c.bank_match_id')->join('bank_reconciliations as b', 'b.id', '=', 'm.bank_reconciliation_id')->join('journal_lines as l', 'l.id', '=', 'c.journal_line_id')
            ->groupBy('m.id')->havingRaw('SUM(l.account_id <> b.account_id) > 0 OR SUM(CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)) <> COALESCE((SELECT SUM(s.amount) FROM bank_statement_lines s WHERE s.bank_match_id = m.id), SUM(CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)))')
            ->selectRaw('m.id')->get();
        foreach ($salah as $s) {
            $masalah[] = "Kelompok rekonsiliasi #{$s->id} jumlahnya tidak sama.";
        }

        return $masalah;
    }

    private function tolak(string $pesan, string $isian = 'rekonsiliasi'): never
    {
        throw ValidationException::withMessages([$isian => $pesan]);
    }
}
