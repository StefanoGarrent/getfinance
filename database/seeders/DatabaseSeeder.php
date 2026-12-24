<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([ChartOfAccountsSeeder::class, StockDefaultsSeeder::class]);

        if (User::exists()) {
            return;
        }

        $password = config('akses.admin_password');
        $generated = blank($password);
        $password = $generated ? Str::password(14, symbols: false) : $password;
        User::create(['username' => 'admin', 'name' => 'Admin', 'password' => $password, 'is_active' => true])->syncRoles(['admin']);

        if ($generated) {
            $this->command?->warn("Password awal admin: {$password} (catat sekarang, tidak ditampilkan lagi)");
        }
    }
}
