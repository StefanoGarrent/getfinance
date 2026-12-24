<?php

namespace App\Models;

use App\Models\Concerns\Dokumen;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashTransfer extends Model
{
    use Dokumen;

    protected function casts(): array
    {
        return ['amount' => 'integer', 'fee' => 'integer', 'from_id' => 'integer', 'to_id' => 'integer', 'fee_account_id' => 'integer'];
    }

    public static function jenis(): Jenis
    {
        return Jenis::Transfer;
    }

    public function awalan(): string
    {
        return 'TF';
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'from_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'to_id');
    }

    public function feeAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'fee_account_id');
    }

    public function periksa(): void {}

    /** Biaya admin ditanggung rekening asal. */
    public function barisJurnal(): array
    {
        return array_values(array_filter([
            ['account_id' => $this->to_id, 'debit' => $this->amount],
            $this->fee ? ['account_id' => $this->fee_account_id, 'debit' => $this->fee, 'memo' => 'Biaya transfer'] : null,
            ['account_id' => $this->from_id, 'credit' => $this->amount + $this->fee],
        ]));
    }

    public function nilai(): int
    {
        return $this->amount;
    }
}
