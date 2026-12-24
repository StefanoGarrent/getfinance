<?php

namespace App\Models;

use App\Models\Concerns\DokumenStok;
use App\Services\Persediaan;
use App\Support\Kuantitas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockTransfer extends Model
{
    use DokumenStok;

    public static function jenis(): Jenis
    {
        return Jenis::PindahGudang;
    }

    public function awalan(): string
    {
        return 'PG';
    }

    public function fromWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id');
    }

    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    /** Nilai persediaan perusahaan tidak berubah, jadi tidak ada jurnal. */
    public function gerakkan(Persediaan $stok): array
    {
        foreach ($this->lines()->get() as $baris) {
            $stok->pindah($this->barang($baris->item_id), $this->from_warehouse_id, $this->to_warehouse_id, Kuantitas::int($baris->base_qty), $this);
        }

        return [];
    }
}
