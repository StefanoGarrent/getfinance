<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Journal;
use App\Models\Period;
use App\Models\Setting;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Satu-satunya pintu untuk menulis jurnal.
 * Semua metode harus dipanggil di dalam transaksi database yang sudah memanggil kunci().
 */
class Pembukuan
{
    /** Buat semua perubahan pembukuan berjalan bergantian. */
    public function kunci(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Pembukuan::kunci() harus di dalam transaksi database.');
        }
        DB::table('settings')->where('key', 'buku')->lockForUpdate()->first();
    }

    /** Tolak tanggal di periode tertutup atau sebelum tanggal mulai. */
    public function periksaTanggal(CarbonInterface $tanggal, bool $saldoAwal = false): void
    {
        $mulai = Setting::startDate() ?? $this->tolak('date', 'Tanggal mulai pembukuan belum diatur. Atur dulu di Perusahaan.');

        if (! $saldoAwal && $tanggal->lt($mulai)) {
            $this->tolak('date', 'Tanggal sebelum pembukuan dimulai ('.$mulai->format('d/m/Y').').');
        }
        if ($this->tertutup($tanggal)) {
            $this->tolak('date', 'Periode '.$tanggal->format('m/Y').' sudah ditutup.');
        }
    }

    public function tertutup(CarbonInterface $tanggal): bool
    {
        return $tanggal->format('Y-m') <= (Period::lastClosed() ?? '');
    }

    /**
     * @param  array<int, array{account_id: int, debit?: int, credit?: int, memo?: ?string, project_id?: ?int}>  $baris
     * @param  array<int, string>  $kendali  akun kendali yang boleh diisi oleh dokumen ini
     */
    public function catat(CarbonInterface $tanggal, string $nomor, ?string $keterangan, array $baris, string $jenis, int $idSumber, int $oleh, array $kendali = []): Journal
    {
        $baris = array_values(array_filter($baris, fn (array $b) => ($b['debit'] ?? 0) !== 0 || ($b['credit'] ?? 0) !== 0));
        $debit = array_sum(array_column($baris, 'debit'));
        $kredit = array_sum(array_column($baris, 'credit'));

        if ($baris === []) {
            $this->tolak('lines', 'Belum ada nilai yang dicatat.');
        }
        if ($debit !== $kredit) {
            $this->tolak('lines', 'Debit '.rupiah($debit).' dan kredit '.rupiah($kredit).' belum sama.');
        }

        $akun = Account::whereIn('id', array_column($baris, 'account_id'))->get()->keyBy('id');
        foreach ($baris as $b) {
            $a = $akun[$b['account_id']] ?? $this->tolak('lines', 'Ada akun yang tidak ditemukan.');
            match (true) {
                ! $a->is_postable => $this->tolak('lines', "{$a->label()} adalah akun induk. Pilih akun di bawahnya."),
                ! $a->is_active => $this->tolak('lines', "{$a->label()} sudah nonaktif."),
                $a->control !== null && ! in_array($a->control, $kendali, true) => $this->tolak('lines', "{$a->label()} hanya diisi otomatis oleh dokumennya."),
                default => null,
            };
        }

        return $this->simpan($tanggal, $nomor, $keterangan, $baris, $jenis, $idSumber, $oleh);
    }

    /** Buat jurnal kebalikan, ditambah baris selisih HPP bila ada. Akun yang kini nonaktif tetap boleh, supaya selalu bisa dibatalkan. */
    public function balik(Journal $jurnal, CarbonInterface $tanggal, int $oleh, array $tambahan = []): Journal
    {
        $baris = $jurnal->lines()->get()->map(fn ($l) => [
            'account_id' => $l->account_id, 'debit' => $l->credit, 'credit' => $l->debit, 'memo' => $l->memo, 'project_id' => $l->project_id,
        ])->all();

        return $this->simpan($tanggal, $jurnal->number.'-BATAL', 'Pembatalan '.$jurnal->number, [...$baris, ...$tambahan], $jurnal->source_type, $jurnal->source_id, $oleh, $jurnal->id);
    }

    /** Nomor berikutnya, mis. JU/2026/12/0001. */
    public function nomor(string $awalan, CarbonInterface $tanggal): string
    {
        $kunci = ['type' => $awalan, 'period' => $tanggal->format('Y-m')];
        DB::table('number_sequences')->insertOrIgnore($kunci + ['last' => 0]);
        DB::table('number_sequences')->where($kunci)->increment('last');
        $urut = DB::table('number_sequences')->where($kunci)->value('last');

        return sprintf('%s/%s/%04d', $awalan, $tanggal->format('Y/m'), $urut);
    }

    private function simpan(CarbonInterface $tanggal, string $nomor, ?string $keterangan, array $baris, string $jenis, int $idSumber, int $oleh, ?int $membalik = null): Journal
    {
        $jurnal = Journal::create([
            'number' => $nomor, 'date' => $tanggal->toDateString(), 'memo' => $keterangan, 'source_type' => $jenis,
            'source_id' => $idSumber, 'reverses_id' => $membalik, 'created_by' => $oleh,
        ]);
        foreach (array_chunk($baris, 200) as $potongan) {
            DB::table('journal_lines')->insert(array_map(fn (array $b) => [
                'journal_id' => $jurnal->id, 'account_id' => $b['account_id'], 'debit' => $b['debit'] ?? 0, 'credit' => $b['credit'] ?? 0,
                'memo' => $b['memo'] ?? null, 'project_id' => $b['project_id'] ?? null,
            ], $potongan));
        }

        return $jurnal;
    }

    private function tolak(string $isian, string $pesan): never
    {
        throw ValidationException::withMessages([$isian => $pesan]);
    }
}
