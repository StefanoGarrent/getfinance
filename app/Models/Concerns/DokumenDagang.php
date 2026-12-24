<?php

namespace App\Models\Concerns;

use App\Models\Contact;
use App\Models\Jenis;
use App\Support\Sisi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Dokumen jual beli. Jual dan beli berbagi tabel; kelas tiap sisi menyebut JENIS-nya.
 * Kelas tahapnya menyediakan: pemakai() dan periksa().
 */
trait DokumenDagang
{
    use Dokumen;

    public static function bootDokumenDagang(): void
    {
        static::addGlobalScope('kind', fn (Builder $q) => $q->where($q->getModel()->getTable().'.kind', static::kind()));
        static::creating(fn ($m) => $m->kind = static::kind());
    }

    public static function jenis(): Jenis
    {
        return static::JENIS;
    }

    public static function sisi(): Sisi
    {
        return static::JENIS->sisi();
    }

    public static function kind(): string
    {
        return static::JENIS === Jenis::Penawaran ? 'quote' : static::sisi()->value;
    }

    public function awalan(): string
    {
        return static::AWALAN;
    }

    /** Jual dan beli berbagi tabel baris, jadi kunci asingnya mengikuti nama tabel. */
    public function getForeignKey(): string
    {
        return str($this->getTable())->singular().'_id';
    }

    public function lines(): HasMany
    {
        return $this->hasMany('App\\Models\\'.str($this->getTable())->singular()->studly().'Line')->orderBy('id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function nilai(): int
    {
        return (int) $this->total;
    }

    /** Dokumen berlaku yang memakai dokumen ini. */
    public function pemakai(): Collection
    {
        return collect();
    }

    /** Dokumen asal dokumen ini. */
    public function asal(): Collection
    {
        return collect();
    }

    public function penghalangBatal(): ?string
    {
        $pemakai = $this->pemakai();

        return $pemakai->isEmpty() ? null : 'Sudah dipakai oleh '.$pemakai->map(fn ($d) => $d::jenis()->nama().' '.$d->number)->join(', ', ' dan ').'. Batalkan itu dulu.';
    }

    /** Asal harus berlaku, dari kontak yang sama, dan tidak lebih baru. */
    protected function periksaAsal(?Model $asal): void
    {
        if ($asal === null) {
            return;
        }
        $pesan = match (true) {
            ! $asal->isPosted() => "{$asal->namaLog()} belum berlaku atau sudah batal.",
            $asal->contact_id !== $this->contact_id => "{$asal->namaLog()} milik kontak lain.",
            $asal->date->gt($this->date) => "Tanggal tidak boleh lebih awal dari {$asal->number} ({$asal->date->format('d/m/Y')}).",
            default => null,
        };
        if ($pesan) {
            $this->tolak($pesan);
        }
    }

    protected function tolak(string $pesan, string $isian = 'lines'): never
    {
        throw ValidationException::withMessages([$isian => $pesan]);
    }
}
