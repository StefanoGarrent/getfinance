<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Tercatat;

    protected $fillable = ['name', 'username', 'is_active', 'password'];

    protected $hidden = ['password', 'remember_token'];

    private ?Collection $roleCache = null;

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_active' => 'boolean'];
    }

    public function namaLog(): string
    {
        return $this->username;
    }

    /** @return Collection<int, string> */
    public function roles(): Collection
    {
        return $this->roleCache ??= DB::table('role_user')->where('user_id', $this->id)->pluck('role');
    }

    /** @param  array<int, string>  $roles */
    public function hasAnyRole(array $roles): bool
    {
        return $this->roles()->intersect($roles)->isNotEmpty();
    }

    /** @param  array<int, string>  $roles */
    public function syncRoles(array $roles): void
    {
        $lama = $this->roles()->sort()->values()->all();
        $baru = collect($roles)->unique()->sort()->values()->all();
        $this->roleCache = null;
        if ($lama === $baru) {
            return;
        }

        DB::table('role_user')->where('user_id', $this->id)->delete();
        DB::table('role_user')->insert(array_map(fn (string $role) => ['user_id' => $this->id, 'role' => $role], $baru));
        ActivityLog::tulis('diubah', $this, ['lama' => ['peran' => $lama], 'baru' => ['peran' => $baru]]);
    }

    public function roleNames(): string
    {
        return $this->roles()->map(fn (string $role) => config("akses.peran.$role", $role))->join(', ');
    }

    /** Keluarkan akun ini dari semua perangkat, kecuali sesi yang disebut. */
    public function endSessions(?string $exceptId = null): void
    {
        DB::table('sessions')->where('user_id', $this->id)
            ->when($exceptId, fn ($query) => $query->where('id', '!=', $exceptId))->delete();
    }
}
