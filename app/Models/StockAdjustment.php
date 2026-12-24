<?php

namespace App\Models;

use App\Models\Concerns\DokumenStok;
use App\Services\Persediaan;
use App\Support\Kuantitas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Penambahan atau pengurangan stok di luar jual beli, misalnya rusak, hilang, atau dipakai sendiri. */
class StockAdjustment extends Model
{
    use DokumenStok;

    public static function jenis(): Jenis
    {
        return Jenis::Penyesuaian;
    }

    public function masuk(): bool
    {
        return $this->direction === 'in';
    }

    public function awalan(): string
    {
        return $this->masuk() ? 'PT' : 'PK';
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function gerakkan(Persediaan $stok): array
    {
        $nilai = [];
        foreach ($this->lines()->get() as $baris) {
            $barang = $this->barang($baris->item_id);
            $qty = Kuantitas::int($baris->base_qty);
            if ($this->masuk()) {
                $n = $baris->unit_cost === null ? $stok->nilaiRata($barang, $qty) : (int) Kuantitas::harga($baris->qty, $baris->unit_cost);
                $stok->masuk($barang, $this->warehouse_id, $qty, $n, $this);
            } else {
                $n = -$stok->keluar($barang, $this->warehouse_id, $qty, $this);
            }
            $baris->update(['value' => abs($n)]);
            $akun = $barang->category->inventory_account_id;
            $nilai[$akun] = ($nilai[$akun] ?? 0) + $n;
        }

        return $this->jurnalStok($nilai, $this->account_id);
    }
}
