<?php

namespace App\Models;

use App\Models\Concerns\DokumenStok;
use App\Services\Persediaan;
use App\Support\Kuantitas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Stok yang sudah ada sebelum pembukuan dimulai, per gudang. */
class OpeningStock extends Model
{
    use DokumenStok;

    public static function jenis(): Jenis
    {
        return Jenis::StokAwal;
    }

    public function awalan(): string
    {
        return 'SS';
    }

    public function adalahSaldoAwal(): bool
    {
        return true;
    }

    public function periksa(): void
    {
        $sudah = OpeningStockLine::whereIn('item_id', $this->lines()->select('item_id'))
            ->whereIn('opening_stock_id', static::posted()->where('warehouse_id', $this->warehouse_id)->select('id'))->with('item')->first();

        $pesan = match (true) {
            ! $this->date->equalTo(Setting::startDate()->subDay()) => 'Tanggal mulai pembukuan sudah berubah. Simpan ulang draf ini dulu.',
            $sudah !== null => "Stok awal {$sudah->item->name} di gudang ini sudah pernah diisi. Batalkan dulu yang lama.",
            default => null,
        };
        if ($pesan) {
            throw ValidationException::withMessages(['lines' => $pesan]);
        }
    }

    public function gerakkan(Persediaan $stok): array
    {
        $nilai = [];
        foreach ($this->lines()->get() as $baris) {
            $barang = $this->barang($baris->item_id);
            $harga = (int) Kuantitas::harga($baris->qty, $baris->unit_cost);
            $stok->masuk($barang, $this->warehouse_id, Kuantitas::int($baris->base_qty), $harga, $this);
            $baris->update(['value' => $harga]);
            $akun = $barang->category->inventory_account_id;
            $nilai[$akun] = ($nilai[$akun] ?? 0) + $harga;
        }

        return $this->jurnalStok($nilai, Account::system('opening_equity')->id);
    }
}
