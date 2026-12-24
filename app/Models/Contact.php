<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use App\Support\Sisi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** Pelanggan, pemasok, atau keduanya. */
class Contact extends Model
{
    use Tercatat;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_customer' => 'boolean', 'is_supplier' => 'boolean', 'is_active' => 'boolean', 'terms' => 'integer', 'price_level_id' => 'integer'];
    }

    public function scopeSide(Builder $query, Sisi $sisi): void
    {
        $query->where($sisi->kolomKontak(), true);
    }

    public function priceLevel(): BelongsTo
    {
        return $this->belongsTo(PriceLevel::class);
    }

    public function label(): string
    {
        return "{$this->code} {$this->name}";
    }

    public function isUsed(?Sisi $sisi = null): bool
    {
        $kinds = $sisi === null ? null : ($sisi->jual() ? ['quote', 'sales'] : ['purchase']);
        foreach (['orders', 'shipments', 'invoices', 'trade_returns', 'payments', 'settlements', 'refunds'] as $table) {
            if (DB::table($table)->where('contact_id', $this->id)->when($kinds, fn ($q) => $q->whereIn('kind', $kinds))->exists()) {
                return true;
            }
        }

        return false;
    }
}
