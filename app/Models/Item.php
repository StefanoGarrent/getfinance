<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use App\Support\Kuantitas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Barang atau jasa. Kolom qty dan value hanya ditulis oleh App\Services\Persediaan. */
class Item extends Model
{
    use Tercatat;

    public const KINDS = ['goods' => 'Barang', 'service' => 'Jasa'];

    protected $guarded = ['id', 'qty', 'value'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'value' => 'integer', 'category_id' => 'integer'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'category_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(ItemUnit::class)->orderBy('factor');
    }

    public function scopeStocked(Builder $query): void
    {
        $query->where('kind', 'goods')->where('is_active', true)->orderBy('name');
    }

    public function isGoods(): bool
    {
        return $this->kind === 'goods';
    }

    public function label(): string
    {
        return "{$this->code} {$this->name}";
    }

    /** HPP rata-rata per satuan dasar, hanya untuk ditampilkan. */
    public function averageCost(): ?string
    {
        return Kuantitas::int($this->qty) > 0 ? bcadd(bcdiv((string) $this->value, $this->qty, 6), '0.005', 2) : null;
    }

    public function isLow(): bool
    {
        return $this->isGoods() && Kuantitas::int($this->min_stock) > 0 && Kuantitas::int($this->qty) <= Kuantitas::int($this->min_stock);
    }

    public function isUsed(): bool
    {
        foreach ([StockMove::class, OpeningStockLine::class, StockTransferLine::class, StockAdjustmentLine::class, StockCountLine::class,
            OrderLine::class, ShipmentLine::class, InvoiceLine::class] as $model) {
            if ($model::where('item_id', $this->id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
