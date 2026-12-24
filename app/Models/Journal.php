<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/** Hanya ditulis oleh App\Services\Pembukuan. */
class Journal extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'immutable_date'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Jurnal tidak boleh diubah. Buat jurnal balik.'));
        static::deleting(fn () => throw new LogicException('Jurnal tidak boleh dihapus. Buat jurnal balik.'));
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('id');
    }

    /** Alamat dokumen asalnya. */
    public function sourceUrl(): string
    {
        return route('dokumen.show', [Jenis::from($this->source_type)->slug(), $this->source_id]);
    }
}
