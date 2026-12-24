<?php

namespace App\Models;

use App\Models\Concerns\DokumenStok;
use App\Services\Persediaan;
use App\Support\Kuantitas;
use Illuminate\Database\Eloquent\Model;

/** Stok opname: hitungan nyata dibandingkan dengan stok pada tanggal itu. */
class StockCount extends Model
{
    use DokumenStok;

    public static function jenis(): Jenis
    {
        return Jenis::Opname;
    }

    public function awalan(): string
    {
        return 'OP';
    }

    public function gerakkan(Persediaan $stok): array
    {
        $nilai = [];
        foreach ($this->lines()->get() as $baris) {
            $barang = $this->barang($baris->item_id);
            $sistem = $stok->pada($barang->id, $this->warehouse_id, $this->date);
            $selisih = Kuantitas::int($baris->base_qty) - $sistem;
            $n = 0;
            if ($selisih > 0) {
                $n = $stok->nilaiRata($barang, $selisih);
                $stok->masuk($barang, $this->warehouse_id, $selisih, $n, $this);
            } elseif ($selisih < 0) {
                $n = -$stok->keluar($barang, $this->warehouse_id, -$selisih, $this);
            }
            $baris->update(['system_qty' => Kuantitas::desimal($sistem), 'value' => $n]);
            $akun = $barang->category->inventory_account_id;
            $nilai[$akun] = ($nilai[$akun] ?? 0) + $n;
        }

        return $this->jurnalStok($nilai, Account::system('stock_adjustment')->id);
    }
}
