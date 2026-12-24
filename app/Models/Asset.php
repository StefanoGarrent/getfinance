<?php

namespace App\Models;

use App\Models\Concerns\Dokumen;
use App\Services\AsetTetap;
use App\Support\Kuantitas;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Aset tetap. Yang baru dibeli membuat jurnal perolehan; yang nilainya sudah ada di buku hanya didaftarkan. */
class Asset extends Model
{
    use Dokumen;

    protected function casts(): array
    {
        return ['acquired_on' => 'immutable_date', 'starts_on' => 'immutable_date', 'cost' => 'integer', 'salvage' => 'integer', 'opening_accumulated' => 'integer', 'life_months' => 'integer',
            'asset_account_id' => 'integer', 'accumulated_account_id' => 'integer', 'expense_account_id' => 'integer', 'offset_account_id' => 'integer'];
    }

    public static function jenis(): Jenis
    {
        return Jenis::Aset;
    }

    public function awalan(): string
    {
        return 'AT';
    }

    public function assetAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'asset_account_id');
    }

    public function accumulatedAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'accumulated_account_id');
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'expense_account_id');
    }

    public function offsetAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'offset_account_id');
    }

    /** Pelepasan yang berlaku, jika ada. */
    public function disposal(): ?AssetDisposal
    {
        return AssetDisposal::posted()->where('asset_id', $this->id)->first();
    }

    public function label(): string
    {
        return trim(($this->number ?? '').' '.$this->name);
    }

    /** Akumulasi penyusutan garis lurus yang seharusnya sampai akhir bulan itu, di luar akumulasi awal. */
    public function seharusnya(CarbonInterface $bulan): int
    {
        if ($this->life_months === 0 || $this->starts_on === null) {
            return 0;
        }
        $berjalan = ($bulan->year - $this->starts_on->year) * 12 + $bulan->month - $this->starts_on->month + 1;

        return Kuantitas::bagian(max(0, $this->cost - $this->salvage - $this->opening_accumulated), max(0, min($berjalan, $this->life_months)), $this->life_months);
    }

    public function periksa(): void {}

    public function barisJurnal(): array
    {
        return $this->offset_account_id === null ? [] : [
            ['account_id' => $this->asset_account_id, 'debit' => $this->cost, 'memo' => $this->name, 'project_id' => $this->project_id],
            ['account_id' => $this->offset_account_id, 'credit' => $this->cost, 'memo' => $this->name, 'project_id' => $this->project_id],
        ];
    }

    public function penghalangBatal(): ?string
    {
        $susut = Depreciation::posted()->whereHas('lines', fn ($q) => $q->where('asset_id', $this->id))->orderByDesc('date')->pluck('number');

        return match (true) {
            $this->disposal() !== null => 'Aset ini sudah dilepas. Batalkan dulu pelepasannya.',
            $susut->isNotEmpty() => 'Aset ini sudah disusutkan. Batalkan dulu '.$susut->join(', ', ' dan ').'.',
            default => null,
        };
    }

    public function nilai(): int
    {
        return $this->cost;
    }

    /** Akumulasi yang sudah tercatat, termasuk akumulasi awal. */
    public function akumulasi(): int
    {
        return $this->opening_accumulated + (AsetTetap::disusutkan([$this->id])[$this->id] ?? 0);
    }
}
