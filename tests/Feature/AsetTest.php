<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Budget;
use App\Models\Depreciation;
use App\Services\AsetTetap;
use App\Services\Laporan;
use App\Services\ProsesDokumen;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class AsetTest extends TestCase
{
    private function aset(array $isi = []): Asset
    {
        return $this->catat('aset', $isi + ['mode' => 'baru', 'name' => 'Mobil boks', 'acquired_on' => '2026-01-10', 'cost' => 10_000, 'salvage' => 0, 'life_months' => 7,
            'asset_account_id' => $this->akun('1502'), 'accumulated_account_id' => $this->akun('1590'), 'expense_account_id' => $this->akun('6108'), 'offset_account_id' => $this->akun('1102')]);
    }

    private function susut(string $bulan): Depreciation
    {
        return $this->catat('penyusutan', ['month' => $bulan]);
    }

    private function saldo(string $kode): int
    {
        return (new Laporan)->saldoAkun(Account::where('code', $kode)->sole());
    }

    public function test_straight_line_ends_exactly_at_the_salvage_value(): void
    {
        $a = $this->aset(['salvage' => 1_000]);
        $this->assertSame([10_000, -10_000], [$this->saldo('1502'), $this->saldo('1102')]);
        $nilai = [];
        foreach (range(1, 7) as $b) {
            $nilai[] = $this->susut(sprintf('2026-%02d', $b))->total;
        }
        $this->assertSame([1_286, 1_285, 1_286, 1_286, 1_286, 1_285, 1_286], $nilai);
        $this->assertSame([9_000, -9_000, 9_000], [$this->saldo('6108'), $this->saldo('1590'), $a->akumulasi()]);
        $this->post('/dokumen/penyusutan', ['month' => '2026-08', 'post' => 1])->assertSessionHasErrors('month');
        $this->post('/dokumen/penyusutan', ['month' => '2026-12', 'post' => 1])->assertSessionHasErrors(['month' => 'Penyusutan dicatat setelah bulannya berakhir.']);
        $this->get("/dokumen/aset/{$a->id}")->assertOk()->assertSee('1.000')->assertSee('7 bulan sejak Januari 2026');
    }

    public function test_missed_and_voided_months_are_caught_up(): void
    {
        $this->aset(['cost' => 12_000, 'life_months' => 12]);
        $feb = $this->susut('2026-02'); // Januari terlewat
        $this->assertSame(2_000, $feb->total);
        $mar = $this->susut('2026-03');
        $this->post("/dokumen/penyusutan/{$feb->id}/batalkan", ['reason' => 'Salah'])->assertSessionHasNoErrors();
        $this->assertSame(1_000, $mar->total);
        $this->assertSame(3_000, $this->susut('2026-04')->total);
        $this->assertSame(4_000, $this->saldo('6108'));
    }

    public function test_existing_asset_is_registered_without_a_journal(): void
    {
        $this->catat('saldo-awal', $this->dataJurnal('2025-12-31', ['1503' => [50_000, 0], '1590' => [0, 20_000]]));
        $this->catat('kas', $this->dataKas('in', '2026-01-05', ['4101' => 1]));
        $this->post('/periode', ['month' => '2026-01']);
        $a = $this->aset(['mode' => 'lama', 'name' => 'Mesin', 'acquired_on' => '2023-05-01', 'cost' => 50_000, 'opening_accumulated' => 20_000, 'life_months' => 30, 'starts_on' => '2026-01', 'asset_account_id' => $this->akun('1503')]);
        $this->assertSame(0, $a->journals()->count());
        $this->assertNull($a->offset_account_id);
        $this->assertSame([], (new AsetTetap(app(ProsesDokumen::class)))->daftar(CarbonImmutable::parse('2026-01-31'), new Laporan)['catatan']);
        $this->assertSame('2026-02-28', AsetTetap::berikutnya()->toDateString()); // Januari sudah ditutup, nilainya ikut Februari
        $this->assertSame(2_000, $this->susut('2026-02')->total);
        $this->get('/laporan/daftar-aset?to=2026-02-28')->assertOk()->assertSee('28.000')->assertDontSee('berbeda dengan daftar ini');

        $this->catat('jurnal-umum', $this->dataJurnal('2026-02-10', ['1503' => [9_000, 0], '1102' => [0, 9_000]]));
        $this->get('/laporan/daftar-aset?to=2026-02-28')->assertSee('berbeda dengan daftar ini')->assertSee('1503 Peralatan: di buku besar Rp 59.000, di daftar aset Rp 50.000.');
    }

    public function test_disposal_books_gain_or_loss_and_blocks_later_changes(): void
    {
        $a = $this->aset(['cost' => 12_000, 'life_months' => 12]);
        $data = ['asset_id' => $a->id, 'date' => '2026-03-15', 'proceeds' => 9_500, 'cash_account_id' => $this->akun('1101'), 'result_account_id' => $this->akun('7199')];
        $this->post('/dokumen/pelepasan-aset', $data + ['post' => 1])->assertSessionHasErrors(['date' => 'Catat dulu penyusutan sampai 02/2026.']);
        $feb = $this->susut('2026-02');
        $this->get('/dokumen/pelepasan-aset/baru?aset='.$a->id)->assertOk()->assertSee('Mobil boks');
        $lepas = $this->catat('pelepasan-aset', $data);
        $this->assertSame([2_000, -500], [$lepas->accumulated, $lepas->hasil()]);
        $this->assertSame([0, 0, 9_500, -500], [$this->saldo('1502'), $this->saldo('1590'), $this->saldo('1101'), $this->saldo('7199')]);
        $this->post('/dokumen/pelepasan-aset', $data + ['post' => 1])->assertSessionHasErrors('asset_id');
        $this->post("/dokumen/penyusutan/{$feb->id}/batalkan", ['reason' => 'coba'])->assertSessionHasErrors('dokumen');
        $this->post("/dokumen/aset/{$a->id}/batalkan", ['reason' => 'coba'])->assertSessionHasErrors('dokumen');
        $this->post('/dokumen/penyusutan', ['month' => '2026-04', 'post' => 1])->assertSessionHasErrors('month');
        foreach (["aset/{$a->id}", "pelepasan-aset/{$lepas->id}", "penyusutan/{$feb->id}"] as $u) {
            $this->get("/dokumen/$u")->assertOk();
            $this->get("/dokumen/$u/cetak")->assertOk();
        }
        // Daftar sebelum tanggal pelepasan tidak berubah.
        $this->assertSame([12_000, 2_000, 10_000], app(AsetTetap::class)->daftar(CarbonImmutable::parse('2026-02-28'), new Laporan)['total']);
        $this->post("/dokumen/pelepasan-aset/{$lepas->id}/batalkan", ['reason' => 'Batal jual'])->assertSessionHasNoErrors();
        $this->assertSame(2_000, $this->susut('2026-04')->total);
        $this->post('/dokumen/pelepasan-aset', $data + ['post' => 1])->assertSessionHasErrors('date'); // sudah disusutkan sampai April

        $tanah = $this->aset(['name' => 'Tanah', 'cost' => 5_000, 'life_months' => 0, 'asset_account_id' => $this->akun('1501')]);
        $this->assertNull($tanah->starts_on);
        $this->assertSame(1_000, $this->catat('pelepasan-aset', ['asset_id' => $tanah->id, 'date' => '2026-06-01', 'proceeds' => 6_000] + $data)->hasil());
        foreach (['aset', 'penyusutan', 'pelepasan-aset'] as $slug) {
            $this->get("/dokumen/$slug")->assertOk();
            $this->get("/dokumen/$slug/csv")->assertOk();
        }
    }

    public function test_wrong_input_is_rejected(): void
    {
        $dasar = ['mode' => 'baru', 'name' => 'A', 'acquired_on' => '2026-01-10', 'cost' => 100, 'life_months' => 10, 'asset_account_id' => $this->akun('1502'), 'accumulated_account_id' => $this->akun('1590'), 'expense_account_id' => $this->akun('6108'), 'offset_account_id' => $this->akun('1102')];
        $this->actingAs($this->finance);
        foreach (['salvage' => 101, 'starts_on' => '2025-12', 'accumulated_account_id' => $this->akun('1502'), 'expense_account_id' => $this->akun('1102'), 'offset_account_id' => $this->akun('2101'), 'acquired_on' => '2027-01-01', 'cost' => 0] as $kolom => $nilai) {
            $this->post('/dokumen/aset', [$kolom => $nilai] + $dasar)->assertSessionHasErrors($kolom);
        }
        $this->assertSame(0, Asset::count());
        $this->get('/dokumen/aset/baru')->assertOk();
        $this->get('/dokumen/penyusutan/baru')->assertOk()->assertSee('Tidak ada yang perlu disusutkan');
        $this->get('/dokumen/pelepasan-aset/baru')->assertOk();
    }

    public function test_nightly_depreciation_runs_only_when_turned_on(): void
    {
        $this->aset(['cost' => 24_000, 'life_months' => 24]);
        $this->artisan('app:periksa')->assertSuccessful();
        $this->assertSame(0, Depreciation::count());
        $this->actingAs($this->viewer)->post('/penyusutan-otomatis', ['nyala' => 1])->assertForbidden();
        $this->actingAs($this->finance)->post('/penyusutan-otomatis', ['nyala' => 1])->assertSessionHas('success');
        $this->artisan('app:periksa')->assertSuccessful();
        $this->artisan('app:periksa')->assertSuccessful();
        $this->assertSame([11, 11_000], [Depreciation::posted()->count(), $this->saldo('6108')]); // sampai November
        $this->travelTo('2027-01-01 01:30:00');
        $this->artisan('app:periksa')->assertSuccessful();
        $this->assertSame('2026-12-31', Depreciation::max('date') === null ? null : substr(Depreciation::max('date'), 0, 10));
        $this->get('/dokumen/penyusutan')->assertSee('Matikan otomatis');
    }

    public function test_budget_is_compared_with_whole_months(): void
    {
        $this->actingAs($this->finance);
        $id = $this->akun('6102');
        $this->put("/anggaran/2026/$id", ['amounts' => array_combine(range(1, 12), array_fill(0, 12, 1_000))])->assertSessionHasNoErrors();
        $this->put('/anggaran/2026/'.$this->akun('4101'), ['amounts' => [1 => 5_000] + array_fill(1, 12, null)])->assertSessionHasNoErrors();
        $this->put("/anggaran/2026/$id", ['amounts' => [1 => 1]])->assertSessionHasErrors('amounts');
        $this->put('/anggaran/2026/'.$this->akun('1102'), ['amounts' => array_fill(1, 12, 1)])->assertNotFound();
        $this->catat('kas', $this->dataKas('out', '2026-01-31', ['6102' => 1_500]));
        $this->catat('kas', $this->dataKas('in', '2026-01-05', ['4101' => 6_000]));

        $l = (new Laporan)->anggaran(CarbonImmutable::parse('2026-01-10'), CarbonImmutable::parse('2026-01-20'));
        $this->assertSame(['anggaran' => 4_000, 'realisasi' => 4_500], $l['total']);
        $sel = collect($l['baris'])->firstWhere(fn ($b) => str_starts_with($b['sel'][0], '6102'))['sel'];
        $this->assertSame([1_000, 1_500, -500, 150.0], array_slice($sel, 1));
        foreach (['/anggaran', "/anggaran/2026/$id", '/laporan/anggaran', '/laporan/anggaran/csv?format=xlsx', '/laporan/anggaran/cetak'] as $u) {
            $this->get($u)->assertOk();
        }
        $this->get("/anggaran/2027/$id")->assertOk()->assertSee('1.500');
        $this->post('/anggaran/2027/salin', ['naik' => 10])->assertSessionHas('success');
        $this->assertSame(1_100, Budget::where('month', '2027-03')->value('amount'));
        $this->post('/anggaran/2027/salin')->assertSessionHas('error');
        $this->actingAs($this->viewer)->get('/anggaran')->assertOk()->assertDontSee('Atur anggaran');
        $this->get("/anggaran/2026/$id")->assertForbidden();
    }
}
