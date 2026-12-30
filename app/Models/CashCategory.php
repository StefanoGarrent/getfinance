<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Keperluan kas dalam bahasa sehari-hari, dan akun yang diisinya. */
class CashCategory extends Model
{
    use Tercatat;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'account_id' => 'integer'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function isUsed(): bool
    {
        return CashEntryLine::where('cash_category_id', $this->id)->exists() || ReimbursementLine::where('cash_category_id', $this->id)->exists();
    }
}
