<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AksesTest extends TestCase
{
    private function attempt(string $password, string $username = 'rina')
    {
        return $this->post('/login', compact('username', 'password'));
    }

    public function test_login_logout_and_lock_after_five_failures(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk();
        for ($i = 0; $i < 5; $i++) {
            $this->attempt('salah')->assertSessionHasErrors('username');
        }
        $this->attempt('password')->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->travel(301)->seconds();
        $this->attempt('password')->assertRedirect('/');
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_each_role_only_reaches_its_pages(): void
    {
        $catatan = $this->catat('kas', $this->dataKas('in', '2026-03-01', ['4101' => 1000]));
        $pages = [
            'semua' => ['/laporan', '/cari?q=KM', '/barang', '/gudang', '/laporan/kartu-stok', '/laporan/stok-gudang', '/dokumen/pindah-gudang'],
            'barang' => ['/barang/baru', '/gudang/baru', '/dokumen/pindah-gudang/baru', '/dokumen/penyesuaian-stok/baru', '/dokumen/stok-opname/baru'],
            'lihat' => ['/akun', '/periode', '/laporan/neraca', '/laporan/nilai-persediaan', '/laporan/neraca/cetak', '/laporan/neraca/csv', '/dokumen/kas', '/dokumen/stok-awal', '/dokumen/kas/csv', "/dokumen/kas/{$catatan->id}", "/dokumen/kas/{$catatan->id}/cetak"],
            'kelola' => ['/dokumen/kas/baru', '/dokumen/transfer/baru', '/dokumen/jurnal-umum/baru', '/dokumen/saldo-awal/baru', '/dokumen/stok-awal/baru', '/kategori', '/akun/baru', '/akun/'.$this->akun('6101').'/edit'],
            'admin' => ['/pengguna', '/pengguna/baru', '/perusahaan', '/log'],
        ];
        $gudang = User::factory()->role('warehouse')->create();
        $boleh = [[$this->admin, ['semua', 'barang', 'lihat', 'kelola', 'admin']], [$this->finance, ['semua', 'barang', 'lihat', 'kelola']], [$this->viewer, ['semua', 'lihat']], [$gudang, ['semua', 'barang']],
            [User::factory()->role('sales')->create(), ['semua']]];

        foreach ($boleh as [$user, $groups]) {
            $this->actingAs($user)->get('/')->assertOk();
            $this->get('/profil')->assertOk();
            foreach ($pages as $group => $urls) {
                foreach ($urls as $url) {
                    $status = $this->get($url)->getStatusCode();
                    $this->assertSame(in_array($group, $groups, true) ? 200 : 403, $status, "{$user->username} $url");
                }
            }
        }

        $this->actingAs($gudang)->get('/cari?q=KM')->assertDontSee($catatan->number);
        $this->actingAs($this->viewer);
        $this->post('/dokumen/kas', $this->dataKas('in', '2026-03-01', ['4101' => 1000]))->assertForbidden();
        $this->post("/dokumen/kas/{$catatan->id}/batalkan", ['reason' => 'coba'])->assertForbidden();
        $this->put("/dokumen/kas/{$catatan->id}/keterangan", ['memo' => 'x'])->assertForbidden();
        $this->post('/periode', ['month' => '2026-01'])->assertForbidden();
        $this->actingAs($this->finance)->delete('/periode', ['month' => '2026-01'])->assertForbidden();
    }

    public function test_admin_manages_users_but_cannot_remove_own_access(): void
    {
        $this->actingAs($this->admin);
        $data = ['name' => 'Sari', 'username' => 'sari', 'password' => 'rahasia-sari', 'roles' => ['sales', 'purchasing']];
        $this->post('/pengguna', ['password' => 'pendek7'] + $data)->assertSessionHasErrors('password');
        $this->post('/pengguna', ['roles' => ['bos']] + $data)->assertSessionHasErrors('roles.0');
        $this->post('/pengguna', $data)->assertSessionHasNoErrors();
        $sari = User::where('username', 'sari')->sole();
        $this->assertTrue($sari->hasAnyRole(['sales']) && $sari->hasAnyRole(['purchasing']));

        DB::table('sessions')->insert(['id' => 'sari', 'user_id' => $sari->id, 'payload' => '', 'last_activity' => time()]);
        $this->put("/pengguna/{$sari->id}", ['name' => 'Sari', 'username' => 'sari', 'roles' => ['viewer'], 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'sari']);
        $this->assertSame(['viewer'], $sari->fresh()->roles()->all());

        $diri = ['name' => 'Dewi', 'username' => 'admin'];
        $this->put("/pengguna/{$this->admin->id}", $diri + ['roles' => ['finance'], 'is_active' => 1])->assertSessionHasErrors('roles');
        $this->put("/pengguna/{$this->admin->id}", $diri + ['roles' => ['admin']])->assertSessionHasErrors('roles');
        $this->assertTrue($this->admin->fresh()->is_active);
    }

    public function test_log_never_contains_passwords_and_cannot_be_changed(): void
    {
        $this->actingAs($this->admin)->post('/pengguna', ['name' => 'Sari', 'username' => 'sari', 'password' => 'rahasia-sari', 'roles' => ['sales']]);
        $this->put('/profil/password', ['current_password' => 'password', 'password' => 'rahasia-baru', 'password_confirmation' => 'rahasia-baru'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('rahasia-baru', $this->admin->fresh()->password));

        $isi = ActivityLog::all()->toJson();
        $this->assertStringContainsString('sari', $isi);
        $this->assertStringNotContainsString('rahasia', $isi);
        $this->assertStringNotContainsString('$2y$', $isi);
        $this->assertStringNotContainsString('password', $isi);

        $this->expectException(\LogicException::class);
        ActivityLog::first()->update(['action' => 'x']);
    }

    public function test_company_profile_and_start_date(): void
    {
        $data = ['company_name' => 'PT Contoh', 'start_date' => '2026-07-01'];
        $this->actingAs($this->admin)->put('/perusahaan', ['start_date' => '2026-07-15'] + $data)->assertSessionHasErrors('start_date');
        $this->put('/perusahaan', $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('activity_logs', ['subject_label' => 'Perusahaan', 'user_name' => 'Dewi']);

        $this->catat('kas', $this->dataKas('in', '2026-07-01', ['4101' => 1000]));
        $this->actingAs($this->admin)->put('/perusahaan', ['start_date' => '2026-08-01'] + $data)->assertSessionHasErrors('start_date');
        $this->put('/perusahaan', ['company_name' => 'PT Baru'] + $data)->assertSessionHasNoErrors();
    }

    public function test_first_admin_is_created_once(): void
    {
        DB::table('activity_logs')->delete();
        User::query()->delete();
        config(['akses.admin_password' => 'awal-admin']);
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);
        $admin = User::sole();
        $this->assertTrue($admin->hasAnyRole(['admin']) && Hash::check('awal-admin', $admin->password));
    }
}
