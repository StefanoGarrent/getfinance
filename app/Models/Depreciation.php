<?php

namespace App\Models;

use App\Models\Concerns\Dokumen;
use App\Services\AsetTetap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/** Penyusutan semua aset untuk satu bulan. Bertanggal akhir bulan. */
class Depreciation extends Model
{
    use Dokumen;

    protected function casts(): array
    {
        return ['total' => 'integer'];
    }

    public static function jenis(): Jenis
    {
        return Jenis::Penyusutan;
    }

    public function awalan(): string
    {
        return 'PY';
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DepreciationLine::class)->orderBy('id');
    }

    /** Dihitung ulang saat berlaku, karena aset bisa berubah sejak draf dibuat. */
    public function periksa(): void
    {
        $hitung = AsetTetap::hitung($this->date);
        if ($hitung->isEmpty()) {
            throw ValidationException::withMessages(['month' => 'Tidak ada lagi yang perlu disusutkan sampai bulan ini.']);
        }
        $this->lines()->delete();
        $this->lines()->createMany($hitung->map(fn ($h) => ['asset_id' => $h->aset->id, 'amount' => $h->jumlah])->all());
        $this->total = (int) $hitung->sum('jumlah');
    }

    public function barisJurnal(): array
    {
        $baris = [];
        foreach ($this->lines()->with('asset')->get()->groupBy(fn ($l) => $l->asset->expense_account_id.'-'.$l->asset->accumulated_account_id) as $isi) {
            $a = $isi->first()->asset;
            $baris[] = ['account_id' => $a->expense_account_id, 'debit' => (int) $isi->sum('amount')];
            $baris[] = ['account_id' => $a->accumulated_account_id, 'credit' => (int) $isi->sum('amount')];
        }

        return $baris;
    }

    public function penghalangBatal(): ?string
    {
        $lepas = AssetDisposal::posted()->whereIn('asset_id', $this->lines()->reorder()->select('asset_id'))->pluck('number');

        return $lepas->isEmpty() ? null : 'Ada asetnya yang sudah dilepas. Batalkan dulu '.$lepas->join(', ', ' dan ').'.';
    }

    public function nilai(): int
    {
        return $this->total;
    }
}
