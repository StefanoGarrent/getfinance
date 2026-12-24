<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Log aktivitas tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Log aktivitas tidak boleh dihapus.'));
    }

    public static function tulis(string $aksi, Model $subjek, array $perubahan = []): void
    {
        $user = auth()->user();

        static::create([
            'user_id' => $user?->id,
            'user_name' => $user?->name,
            'action' => $aksi,
            'subject_type' => $subjek->getTable(),
            'subject_id' => is_int($subjek->getKey()) ? $subjek->getKey() : null,
            'subject_label' => mb_substr(method_exists($subjek, 'namaLog') ? $subjek->namaLog() : '#'.$subjek->getKey(), 0, 255),
            'changes' => $perubahan ?: null,
            'ip' => request()->ip(),
        ]);
    }
}
