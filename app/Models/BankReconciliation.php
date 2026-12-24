<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Pencocokan satu rekening dengan rekening korannya sampai satu tanggal. */
class BankReconciliation extends Model
{
    use Tercatat;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'immutable_date', 'ending_balance' => 'integer', 'finished_at' => 'datetime', 'account_id' => 'integer'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function finisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finished_by');
    }

    public function statementLines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class)->orderBy('date')->orderBy('id');
    }

    public function isOpen(): bool
    {
        return $this->finished_at === null;
    }

    /** Hanya yang terakhir untuk rekening ini yang boleh dibuka atau dihapus. */
    public function isLatest(): bool
    {
        return ! static::where('account_id', $this->account_id)->where('date', '>', $this->date->toDateString())->exists();
    }

    public function namaLog(): string
    {
        return 'Rekonsiliasi '.$this->account()->value('name').' '.$this->date->format('d/m/Y');
    }
}
