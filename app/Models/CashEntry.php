<?php

namespace App\Models;

use App\Models\Concerns\Dokumen;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Uang masuk atau keluar di luar faktur. */
class CashEntry extends Model
{
    use Dokumen;

    protected function casts(): array
    {
        return ['total' => 'integer', 'cash_account_id' => 'integer'];
    }

    public static function jenis(): Jenis
    {
        return Jenis::Kas;
    }

    public function masuk(): bool
    {
        return $this->direction === 'in';
    }

    public function awalan(): string
    {
        return $this->masuk() ? 'KM' : 'KK';
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'cash_account_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CashEntryLine::class)->orderBy('id');
    }

    public function periksa(): void {}

    public function barisJurnal(): array
    {
        [$kas, $lawan] = $this->masuk() ? ['debit', 'credit'] : ['credit', 'debit'];
        $baris = $this->lines()->get();

        $barisKas = [['account_id' => $this->cash_account_id, $kas => $baris->sum('amount'), 'memo' => $this->party, 'project_id' => $this->project_id]];
        $barisLawan = $baris->map(fn ($l) => ['account_id' => $l->account_id, $lawan => $l->amount, 'memo' => $l->memo, 'project_id' => $this->project_id])->all();

        return $this->masuk() ? [...$barisKas, ...$barisLawan] : [...$barisLawan, ...$barisKas]; // debit dulu
    }

    public function nilai(): int
    {
        return $this->total;
    }
}
