<?php

namespace App\Models\Concerns;

use App\Models\Attachment;
use App\Models\Journal;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Perilaku yang sama untuk semua dokumen. Kelas pemakainya menyediakan:
 * jenis(), awalan(), barisJurnal(), periksa(), nilai(), dan kolom $barisSalin bila punya baris.
 */
trait Dokumen
{
    use Tercatat;

    public function initializeDokumen(): void
    {
        $this->guard(['id']);
        $this->mergeCasts([
            'date' => 'immutable_date', 'reversal_date' => 'immutable_date', 'posted_at' => 'datetime', 'voided_at' => 'datetime',
        ]);
    }

    /** Saldo awal bertanggal sehari sebelum pembukuan dimulai. */
    public function adalahSaldoAwal(): bool
    {
        return false;
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }

    public function isVoid(): bool
    {
        return $this->status === 'void';
    }

    public function statusName(): string
    {
        return ['draft' => 'Draf', 'posted' => 'Berlaku', 'void' => 'Batal'][$this->status];
    }

    public function journals(): HasMany
    {
        return $this->hasMany(Journal::class, 'source_id')->where('source_type', static::jenis()->value)->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class, 'document_id')->where('document_type', static::jenis()->value)->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function namaLog(): string
    {
        return static::jenis()->nama().' '.($this->number ?? 'draf #'.$this->id);
    }

    /** Isi kolom jumlah di daftar. */
    public function ringkas(): string
    {
        return angka($this->nilai());
    }

    /** Alasan dokumen ini belum bisa dibatalkan, atau null. */
    public function penghalangBatal(): ?string
    {
        return null;
    }

    public function scopePosted(Builder $query): void
    {
        $query->where('status', 'posted');
    }
}
