<?php

namespace App\Services;

use App\Models\Item;
use App\Models\Jenis;
use App\Models\Warehouse;
use App\Support\Kuantitas;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Laporan stok, dengan bentuk yang sama seperti App\Services\Laporan. Kolom berawalan "~" berisi jumlah barang. */
class LaporanStok
{
    public function kartu(?Item $barang, ?Warehouse $gudang, CarbonImmutable $dari, CarbonImmutable $sampai, bool $hpp): array
    {
        $kolom = ['Tanggal', 'Nomor', 'Gudang', '~Masuk', '~Keluar', '~Sisa'];
        $nilaiTampil = $hpp && ! $gudang; // nilai dihitung untuk seluruh perusahaan
        if ($nilaiTampil) {
            array_push($kolom, '#Nilai', '#Sisa nilai');
        }
        $kosong = ['judul' => 'Kartu stok'.($barang ? ' '.$barang->label() : ''), 'periode' => tanggal($dari).' sampai '.tanggal($sampai), 'kolom' => $kolom, 'baris' => [], 'satuan' => $barang?->unit];
        if (! $barang) {
            return $kosong;
        }

        $q = fn () => DB::table('stock_moves as m')->where('m.item_id', $barang->id)->when($gudang, fn ($q) => $q->where('m.warehouse_id', $gudang->id));
        $awal = $q()->where('m.date', '<', $dari->toDateString())->selectRaw('COALESCE(SUM(m.qty), 0) as q, COALESCE(SUM(m.value), 0) as v')->first();
        [$sisa, $nilai] = [Kuantitas::int($awal->q), (int) $awal->v];
        $masuk = $keluar = 0;
        $baris = [$this->baris([null, 'Stok awal', null, null, null, Kuantitas::desimal($sisa), null, $nilai], null, $nilaiTampil)];
        foreach ($q()->join('warehouses as w', 'w.id', '=', 'm.warehouse_id')->whereBetween('m.date', [$dari->toDateString(), $sampai->toDateString()])->orderBy('m.date')->orderBy('m.id')
            ->get(['m.date', 'm.number', 'm.qty', 'm.value', 'm.source_type', 'm.source_id', 'w.name']) as $r) {
            $n = Kuantitas::int($r->qty);
            $sisa += $n;
            $nilai += $r->value;
            $n > 0 ? $masuk += $n : $keluar -= $n;
            $baris[] = $this->baris([CarbonImmutable::parse($r->date)->format('d/m/Y'), $r->number, $r->name, $n > 0 ? Kuantitas::desimal($n) : null, $n < 0 ? Kuantitas::desimal(-$n) : null,
                Kuantitas::desimal($sisa), (int) $r->value, $nilai], route('dokumen.show', [Jenis::from($r->source_type)->slug(), $r->source_id]), $nilaiTampil);
        }
        $baris[] = ['jenis' => 'total'] + $this->baris([null, 'Total', null, Kuantitas::desimal($masuk), Kuantitas::desimal($keluar), Kuantitas::desimal($sisa), null, $nilai], null, $nilaiTampil);

        return ['baris' => $baris, 'total' => ['sisa' => $sisa, 'nilai' => $nilai]] + $kosong;
    }

    /** Jumlah setiap barang di setiap gudang. */
    public function perGudang(CarbonImmutable $per): array
    {
        $gudang = Warehouse::orderBy('name')->get()->keyBy('id');
        $data = DB::table('stock_moves')->where('date', '<=', $per->toDateString())->groupBy('item_id', 'warehouse_id')
            ->selectRaw('item_id, warehouse_id, SUM(qty) as qty')->having('qty', '<>', 0)->get()->groupBy('item_id');
        $gudang = $gudang->only($data->flatten()->pluck('warehouse_id')->unique()->all());

        $baris = [];
        foreach (Item::whereIn('id', $data->keys())->orderBy('name')->get() as $barang) {
            $qty = $data[$barang->id]->mapWithKeys(fn ($r) => [$r->warehouse_id => Kuantitas::int($r->qty)]);
            $baris[] = $this->baris([$barang->label(), $barang->unit, ...$gudang->keys()->map(fn ($g) => isset($qty[$g]) ? Kuantitas::desimal($qty[$g]) : null), Kuantitas::desimal($qty->sum())],
                route('laporan', ['kartu-stok', 'item_id' => $barang->id]));
        }

        return ['judul' => 'Stok per gudang', 'periode' => 'Per '.tanggal($per), 'kolom' => ['Barang', 'Satuan', ...$gudang->map(fn ($g) => '~'.$g->name)->values(), '~Jumlah'], 'baris' => $baris];
    }

    /** Nilai setiap barang. Dengan gudang, nilainya dibagi menurut jumlah. */
    public function nilai(CarbonImmutable $per, ?Warehouse $gudang): array
    {
        $data = DB::table('stock_moves')->where('date', '<=', $per->toDateString())->groupBy('item_id')
            ->selectRaw('item_id, SUM(qty) as qty, SUM(value) as value, SUM(CASE WHEN warehouse_id = ? THEN qty ELSE 0 END) as sini', [$gudang?->id ?? 0])->get()->keyBy('item_id');
        $baris = [];
        $total = 0;
        foreach (Item::whereIn('id', $data->keys())->orderBy('name')->get() as $barang) {
            $d = $data[$barang->id];
            [$semua, $nilai] = [Kuantitas::int($d->qty), (int) $d->value];
            $qty = $gudang ? Kuantitas::int($d->sini) : $semua;
            if ($qty === 0) {
                continue;
            }
            $bagian = $qty === $semua ? $nilai : Kuantitas::bagian($nilai, $qty, $semua);
            $baris[] = $this->baris([$barang->label(), $barang->unit, Kuantitas::desimal($qty), Kuantitas::bagian($nilai, Kuantitas::SATU, $semua), $bagian],
                route('laporan', ['kartu-stok', 'item_id' => $barang->id, 'to' => $per->toDateString()]));
            $total += $bagian;
        }
        $baris[] = ['jenis' => 'total'] + $this->baris(['Total', null, null, null, $total], null);

        return ['judul' => 'Nilai persediaan'.($gudang ? ' '.$gudang->name : ''), 'periode' => 'Per '.tanggal($per), 'kolom' => ['Barang', 'Satuan', '~Jumlah', '#HPP rata-rata', '#Nilai'], 'baris' => $baris, 'total' => $total];
    }

    private function baris(array $sel, ?string $url, bool $lengkap = true): array
    {
        return ['jenis' => 'baris', 'sel' => $lengkap ? $sel : array_slice($sel, 0, 6), 'tingkat' => 0, 'url' => $url];
    }
}
