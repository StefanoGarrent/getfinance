<?php

namespace App\Models\Concerns;

use App\Models\Item;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Dokumen yang menggerakkan stok. Kelas pemakainya menyediakan gerakkan(Persediaan): array berisi baris jurnal. */
trait DokumenStok
{
    use Dokumen;

    public function lines(): HasMany
    {
        return $this->hasMany(static::class.'Line')->orderBy('id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function periksa(): void {}

    /** Total nilai yang bergerak. Nol selama masih draf. */
    public function nilai(): int
    {
        return (int) abs($this->relationLoaded('lines') ? $this->lines->sum('value') : $this->lines()->sum('value'));
    }

    public function ringkas(): string
    {
        return ($this->lines_count ?? $this->lines()->count()).' barang';
    }

    /**
     * Kumpulkan nilai per akun persediaan lalu lawankan dengan satu akun.
     *
     * @param  array<int, int>  $nilai  id akun persediaan => nilai masuk (positif) atau keluar (negatif)
     */
    protected function jurnalStok(array $nilai, int $akunLawan): array
    {
        $baris = [];
        foreach ($nilai as $akun => $n) {
            if ($n !== 0) {
                $baris[] = ['account_id' => $akun, $n > 0 ? 'debit' : 'credit' => abs($n), 'project_id' => $this->project_id];
                $baris[] = ['account_id' => $akunLawan, $n > 0 ? 'credit' : 'debit' => abs($n), 'project_id' => $this->project_id];
            }
        }
        usort($baris, fn ($a, $b) => isset($b['debit']) <=> isset($a['debit'])); // debit dulu

        return $baris;
    }

    /** Barang di baris ini, dengan kategorinya. */
    protected function barang(int $id): Item
    {
        return Item::with('category')->findOrFail($id);
    }
}
