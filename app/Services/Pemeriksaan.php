<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Jenis;
use App\Models\Reimbursement;
use App\Models\Setting;
use App\Models\ShipmentLine;
use App\Support\Kuantitas;
use App\Support\Sisi;
use Illuminate\Support\Facades\DB;

/** Memastikan semua angka saling cocok. Dijalankan setiap malam dan di akhir tes. */
class Pemeriksaan
{
    /** @return array<int, string> daftar ketidakcocokan; kosong berarti semuanya cocok */
    public function jalankan(): array
    {
        $masalah = DB::table('journals as j')->leftJoin('journal_lines as l', 'l.journal_id', '=', 'j.id')->groupBy('j.id', 'j.number')
            ->havingRaw('COALESCE(SUM(l.debit), 0) <> COALESCE(SUM(l.credit), 0) OR COUNT(l.id) < 2')
            ->selectRaw('j.number, COALESCE(SUM(l.debit), 0) as d, COALESCE(SUM(l.credit), 0) as k')->get()
            ->map(fn ($r) => "Jurnal {$r->number} tidak seimbang: debit ".rupiah((int) $r->d).', kredit '.rupiah((int) $r->k).'.')->all();

        foreach (Jenis::cases() as $jenis) {
            $model = new ($jenis->model());
            $jumlah = DB::table($model->getTable().' as d')->when($jenis->sisi(), fn ($q) => $q->where('d.kind', $model::kind()))
                ->leftJoin('journals as j', fn ($q) => $q->on('j.source_id', '=', 'd.id')->where('j.source_type', $jenis->value))
                ->groupBy('d.id', 'd.number', 'd.status')
                ->selectRaw('d.id, d.number, d.status, COUNT(CASE WHEN j.id IS NOT NULL AND j.reverses_id IS NULL THEN 1 END) as asal, COUNT(j.reverses_id) as balik')->get();
            foreach ($jumlah as $r) {
                $harus = ['draft' => [0, 0], 'posted' => [1, 0], 'void' => [1, 1]][$r->status];
                // Dokumen tanpa nilai, misalnya pindah gudang dan pesanan, tidak punya jurnal.
                $tanpaNilai = $jenis->jurnalOpsional() && (int) $r->asal === 0 && $r->status !== 'draft';
                if (! $tanpaNilai && [(int) $r->asal, (int) $r->balik] !== $harus) {
                    $masalah[] = "{$jenis->nama()} ".($r->number ?? "draf #{$r->id}").' tidak punya jurnal yang sesuai statusnya.';
                }
            }
        }

        return [...$masalah, ...$this->stok(), ...$this->dagang(), ...Rekonsiliasi::periksa(), ...$this->aset(), ...$this->reimburse()];
    }

    /** Utang reimburse harus sama dengan yang belum diganti. @return array<int, string> */
    private function reimburse(): array
    {
        $akun = Account::where('system_key', 'reimburse')->first();
        $saldo = $akun ? app(Laporan::class)->saldoAkun($akun) : 0;
        $belum = (int) Reimbursement::unpaid()->sum('total');

        return $saldo === $belum ? [] : ["{$akun?->label()} di buku besar ".rupiah($saldo).', sedangkan yang belum diganti '.rupiah($belum).'.'];
    }

    /** @return array<int, string> */
    private function aset(): array
    {
        $aset = Asset::posted()->get();
        $susut = AsetTetap::disusutkan($aset->pluck('id')->all());

        return $aset->filter(fn ($a) => $a->opening_accumulated + ($susut[$a->id] ?? 0) + $a->salvage > $a->cost)->map(fn ($a) => "Aset {$a->label()} disusutkan melebihi nilainya.")->values()->all();
    }

    /** Sisa tagihan, uang muka, dan barang antara harus sama dengan akunnya. @return array<int, string> */
    private function dagang(): array
    {
        $masalah = [];
        $bandingkan = function (string $kunci, int $seharusnya) use (&$masalah) {
            $akun = Account::system($kunci);
            $saldo = app(Laporan::class)->saldoAkun($akun);
            if ($saldo !== $seharusnya) {
                $masalah[] = "{$akun->label()} di buku besar ".rupiah($saldo).', sedangkan rincian dokumennya '.rupiah($seharusnya).'.';
            }
        };
        if (! Account::where('system_key', 'receivable')->exists()) {
            return [];
        }

        foreach (Sisi::cases() as $sisi) {
            $faktur = Sisa::tagihan($sisi)->get();
            foreach ($faktur->filter(fn ($f) => $f->sisa < 0) as $f) {
                $masalah[] = "Faktur {$f->number} dibayar melebihi nilainya.";
            }
            $saldo = Sisa::saldo($sisi);
            foreach ($saldo->filter(fn ($s) => $s->sisa < 0) as $s) {
                $masalah[] = "Saldo {$s->number} terpakai melebihi nilainya.";
            }
            $bandingkan($sisi->tagihan(), (int) $faktur->sum('sisa') - $saldo->where('jenis', 'trade_return')->sum('sisa'));
            $bandingkan($sisi->uangMuka(), $saldo->where('jenis', 'payment')->sum(fn ($s) => $s->sisa - $s->sisa_pajak));
            $baris = ShipmentLine::whereIn('shipment_id', DB::table('shipments')->where('kind', $sisi->value)->where('status', 'posted')->select('id'))->get();
            $bandingkan($sisi->antara(), (int) $baris->chunk(1000)->sum(fn ($b) => Sisa::kiriman($b)->sum(fn ($s) => $s[1])));
        }

        return $masalah;
    }

    /** Kartu stok, posisi barang, isi gudang, dan buku besar harus sama. @return array<int, string> */
    private function stok(): array
    {
        $masalah = [];
        $kartu = DB::table('stock_moves')->groupBy('item_id')->selectRaw('item_id, SUM(qty) as qty, SUM(value) as value')->get()->keyBy('item_id');
        $gudang = DB::table('stock_levels')->groupBy('item_id')->selectRaw('item_id, SUM(qty) as qty')->pluck('qty', 'item_id');
        foreach (DB::table('items')->get(['id', 'name', 'qty', 'value']) as $b) {
            [$q, $v] = [Kuantitas::int($b->qty), (int) $b->value];
            if ($q !== Kuantitas::int($kartu[$b->id]->qty ?? 0) || $v !== (int) ($kartu[$b->id]->value ?? 0) || $q !== Kuantitas::int($gudang[$b->id] ?? 0)) {
                $masalah[] = "Stok {$b->name} tidak sama dengan kartu stoknya.";
            }
            if ($q === 0 && $v !== 0) {
                $masalah[] = "Stok {$b->name} nol tetapi masih bernilai ".rupiah($v).'.';
            }
        }
        $perGudang = DB::table('stock_moves')->groupBy('item_id', 'warehouse_id')->selectRaw('item_id, warehouse_id, SUM(qty) as qty')->get();
        $isi = DB::table('stock_levels')->get()->mapWithKeys(fn ($r) => ["$r->item_id-$r->warehouse_id" => Kuantitas::int($r->qty)]);
        foreach ($perGudang as $r) {
            if (Kuantitas::int($r->qty) !== ($isi["$r->item_id-$r->warehouse_id"] ?? 0)) {
                $masalah[] = "Isi gudang #{$r->warehouse_id} untuk barang #{$r->item_id} tidak sama dengan kartu stoknya.";
            }
        }

        $nilai = DB::table('items as i')->join('item_categories as c', 'c.id', '=', 'i.category_id')->groupBy('c.inventory_account_id')
            ->selectRaw('c.inventory_account_id as akun, SUM(i.value) as nilai')->pluck('nilai', 'akun');
        $buku = DB::table('accounts as a')->leftJoin('journal_lines as l', 'l.account_id', '=', 'a.id')->where('a.control', 'inventory')->groupBy('a.id', 'a.code', 'a.name')
            ->selectRaw('a.id, a.code, a.name, COALESCE(SUM(l.debit), 0) as d, COALESCE(SUM(l.credit), 0) as k')->get();
        foreach ($buku as $a) {
            $saldo = (int) $a->d - (int) $a->k;
            if ($saldo !== (int) ($nilai[$a->id] ?? 0)) {
                $masalah[] = "{$a->code} {$a->name} di buku besar ".rupiah($saldo).', sedangkan nilai stoknya '.rupiah((int) ($nilai[$a->id] ?? 0)).'.';
            }
        }

        return $masalah;
    }

    /** Jalankan dan simpan hasilnya untuk dashboard. @return array<int, string> */
    public function simpan(): array
    {
        $masalah = $this->jalankan();
        Setting::put('pemeriksaan', json_encode(['waktu' => now()->toDateTimeString(), 'masalah' => array_slice($masalah, 0, 50)]));

        return $masalah;
    }

    /** @return array{waktu: string, masalah: array<int, string>}|null */
    public static function terakhir(): ?array
    {
        return json_decode(Setting::find('pemeriksaan')?->value ?? 'null', true);
    }
}
