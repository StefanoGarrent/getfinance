<?php

namespace App\Models;

use App\Models\Concerns\Dokumen;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManualJournal extends Model
{
    use Dokumen;

    public static function jenis(): Jenis
    {
        return Jenis::Jurnal;
    }

    public function awalan(): string
    {
        return 'JU';
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ManualJournalLine::class)->orderBy('id');
    }

    public function periksa(): void {}

    public function barisJurnal(): array
    {
        return $this->lines()->get()->map(fn ($l) => $l->only('account_id', 'debit', 'credit', 'memo') + ['project_id' => $this->project_id])->all();
    }

    public function nilai(): int
    {
        return (int) ($this->attributes['lines_sum_debit'] ?? $this->lines()->sum('debit'));
    }
}
