<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Hanya ditulis oleh App\Services\Persediaan. */
class StockMove extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'immutable_date', 'value' => 'integer', 'item_id' => 'integer', 'warehouse_id' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Mutasi stok tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Mutasi stok tidak boleh dihapus.'));
    }
}
