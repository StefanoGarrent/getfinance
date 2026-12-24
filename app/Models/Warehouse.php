<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Warehouse extends Model
{
    use Tercatat;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('name');
    }

    public function hasStock(): bool
    {
        return DB::table('stock_levels')->where('warehouse_id', $this->id)->where('qty', '>', 0)->exists();
    }

    public function isUsed(): bool
    {
        return StockMove::where('warehouse_id', $this->id)->exists()
            || OpeningStock::where('warehouse_id', $this->id)->exists()
            || StockAdjustment::where('warehouse_id', $this->id)->exists()
            || StockCount::where('warehouse_id', $this->id)->exists()
            || DB::table('shipments')->where('warehouse_id', $this->id)->exists()
            || DB::table('invoices')->where('warehouse_id', $this->id)->exists()
            || DB::table('trade_returns')->where('warehouse_id', $this->id)->exists()
            || StockTransfer::where('from_warehouse_id', $this->id)->orWhere('to_warehouse_id', $this->id)->exists();
    }
}
