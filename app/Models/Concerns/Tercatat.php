<?php

namespace App\Models\Concerns;

use App\Models\ActivityLog;
use Illuminate\Support\Arr;

/** Catat setiap penambahan, perubahan, dan penghapusan ke log aktivitas. */
trait Tercatat
{
    public static function bootTercatat(): void
    {
        static::created(fn ($m) => ActivityLog::tulis('dibuat', $m, ['baru' => $m->untukLog($m->getAttributes())]));
        static::deleted(fn ($m) => ActivityLog::tulis('dihapus', $m, ['lama' => $m->untukLog($m->getOriginal())]));
        static::updated(function ($m) {
            $baru = $m->untukLog($m->getChanges());
            if ($baru !== []) {
                ActivityLog::tulis('diubah', $m, ['lama' => Arr::only($m->untukLog($m->getRawOriginal()), array_keys($baru)), 'baru' => $baru]);
            }
        });
    }

    /** Buang kolom teknis dan rahasia. */
    protected function untukLog(array $atribut): array
    {
        return Arr::except($atribut, ['id', 'password', 'remember_token', 'created_at', 'updated_at', 'posted_at', 'posted_by', 'voided_at', 'voided_by', 'created_by']);
    }

    public function namaLog(): string
    {
        return (string) ($this->number ?? $this->code ?? $this->name ?? '#'.$this->getKey());
    }
}
