<?php

namespace Tests;

use App\Models\Account;
use App\Models\Jenis;
use App\Models\Setting;
use App\Models\User;
use App\Services\Pemeriksaan;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\StockDefaultsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $finance;

    protected User $viewer;

    protected bool $periksaDiAkhir = true;

    protected function setUp(): void
    {
        parent::setUp();

        // Tes mengosongkan database; jangan pernah menyentuh database kerja.
        if (config('database.connections.mysql.database') !== 'getfinance_test') {
            throw new RuntimeException('Tes hanya boleh memakai database getfinance_test.');
        }

        $this->withoutVite();
        $this->travelTo('2026-12-23 09:00:00');
        $this->seed([ChartOfAccountsSeeder::class, StockDefaultsSeeder::class]);
        Setting::put('start_date', '2026-01-01');
        $this->admin = User::factory()->role('admin')->create(['name' => 'Dewi', 'username' => 'admin']);
        $this->finance = User::factory()->role('finance')->create(['name' => 'Rina', 'username' => 'rina']);
        $this->viewer = User::factory()->role('viewer')->create(['name' => 'Budi', 'username' => 'budi']);
    }

    /** Setelah setiap tes, semua angka harus tetap saling cocok. */
    protected function tearDown(): void
    {
        try {
            if ($this->app && $this->periksaDiAkhir) {
                $this->assertSame([], (new Pemeriksaan)->jalankan());
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function akun(string $code): int
    {
        return Account::where('code', $code)->valueOrFail('id');
    }

    /** @param  array<string, array{0: int, 1: int}>  $lines  kode akun => [debit, kredit] */
    protected function dataJurnal(string $date, array $lines): array
    {
        return ['date' => $date, 'memo' => 'Uji', 'lines' => collect($lines)->map(fn ($l, $code) => ['account_id' => $this->akun((string) $code), 'debit' => $l[0], 'credit' => $l[1]])->values()->all()];
    }

    protected function dataKas(string $direction, string $date, array $lines, string $cash = '1102'): array
    {
        return ['date' => $date, 'direction' => $direction, 'cash_account_id' => $this->akun($cash), 'party' => 'CV Maju',
            'lines' => collect($lines)->map(fn ($amount, $code) => ['account_id' => $this->akun((string) $code), 'amount' => $amount])->values()->all()];
    }

    /** Simpan dan berlakukan lewat formulir, seperti pengguna. */
    protected function catat(string $slug, array $data): Model
    {
        $this->actingAs($this->finance)->post("/dokumen/$slug", $data + ['post' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $dokumen = Jenis::fromSlug($slug)->model()::latest('id')->first();
        $this->assertTrue($dokumen->isPosted());

        return $dokumen;
    }
}
