<?php

namespace App\Models;

use App\Models\Concerns\Dokumen;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/** Aset dijual atau dibuang. Harga dan akumulasinya ditutup, selisihnya menjadi laba atau rugi. */
class AssetDisposal extends Model
{
    use Dokumen;

    protected function casts(): array
    {
        return ['proceeds' => 'integer', 'accumulated' => 'integer', 'asset_id' => 'integer', 'cash_account_id' => 'integer', 'result_account_id' => 'integer'];
    }

    public static function jenis(): Jenis
    {
        return Jenis::Pelepasan;
    }

    public function awalan(): string
    {
        return 'PA';
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'cash_account_id');
    }

    public function resultAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'result_account_id');
    }

    public function periksa(): void
    {
        $aset = $this->asset()->first();
        $sebelumnya = $this->date->startOfMonth()->subDay();
        $susut = Depreciation::posted()->where('date', '>', $this->date->toDateString())->whereHas('lines', fn ($q) => $q->where('asset_id', $aset->id))->orderByDesc('date')->first();
        $pesan = match (true) {
            ! $aset->isPosted() => ['asset_id', 'Aset ini belum berlaku atau sudah batal.'],
            $aset->disposal() !== null => ['asset_id', 'Aset ini sudah dilepas.'],
            $this->date->lt($aset->acquired_on) => ['date', 'Tanggal tidak boleh sebelum aset diperoleh ('.$aset->acquired_on->format('d/m/Y').').'],
            $susut !== null => ['date', "Aset ini sudah disusutkan sampai {$susut->date->format('m/Y')}. Pakai tanggal sesudahnya, atau batalkan dulu {$susut->number}."],
            $aset->akumulasi() - $aset->opening_accumulated < $aset->seharusnya($sebelumnya) => ['date', 'Catat dulu penyusutan sampai '.$sebelumnya->format('m/Y').'.'],
            default => null,
        };
        if ($pesan) {
            throw ValidationException::withMessages([$pesan[0] => $pesan[1]]);
        }
        $this->accumulated = $aset->akumulasi();
    }

    public function barisJurnal(): array
    {
        $aset = $this->asset()->first();
        $hasil = $this->hasil($aset);

        return array_map(fn ($b) => $b + ['memo' => $aset->name, 'project_id' => $this->project_id], array_values(array_filter([
            $this->proceeds ? ['account_id' => $this->cash_account_id, 'debit' => $this->proceeds] : null,
            $this->accumulated ? ['account_id' => $aset->accumulated_account_id, 'debit' => $this->accumulated] : null,
            $hasil < 0 ? ['account_id' => $this->result_account_id, 'debit' => -$hasil] : null,
            ['account_id' => $aset->asset_account_id, 'credit' => $aset->cost],
            $hasil > 0 ? ['account_id' => $this->result_account_id, 'credit' => $hasil] : null,
        ])));
    }

    /** Laba positif, rugi negatif. */
    public function hasil(?Asset $aset = null): int
    {
        return $this->proceeds + $this->accumulated - ($aset ?? $this->asset)->cost;
    }

    public function nilai(): int
    {
        return $this->proceeds;
    }
}
