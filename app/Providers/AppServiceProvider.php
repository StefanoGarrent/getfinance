<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        foreach (config('akses.kemampuan') as $kemampuan => $peran) {
            Gate::define($kemampuan, fn (User $user) => $user->hasAnyRole($peran));
        }
    }
}
