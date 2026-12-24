<?php

namespace Tests\Feature;

use App\Http\Controllers\LaporanController;
use App\Models\Account;
use App\Models\Setting;
use App\Services\Laporan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LaporanTest extends TestCase
{
    private function tgl(string $t): CarbonImmutable
    {
        return CarbonImmutable::parse($t);
    }

    /** Dua tahun buku: 2025 laba 30 juta, 2026 laba 12 juta. */
    private function duaTahun(): Laporan
    {
        Setting::put('start_date', '2025-01-01');
        $this->catat('saldo-awal', ['lines' => [['account_id' => $this->akun('1102'), 'debit' => 100_000_000], ['account_id' => $this->akun('3101'), 'credit' => 100_000_000]]]);
        $this->catat('kas', $this->dataKas('in', '2025-05-01', ['4101' => 80_000_000]));
        $this->catat('kas', $this->dataKas('out', '2025-06-01', ['6101' => 50_000_000]));
        $this->catat('kas', $this->dataKas('out', '2025-07-01', ['1502' => 40_000_000]));
        $this->catat('kas', $this->dataKas('in', '2026-02-01', ['4101' => 20_000_000, '2201' => 25_000_000]));
        $this->catat('jurnal-umum', $this->dataJurnal('2026-03-31', ['6108' => [8_000_000, 0], '1590' => [0, 8_000_000]]));
        $this->catat('transfer', ['date' => '2026-04-01', 'from_id' => $this->akun('1102'), 'to_id' => $this->akun('1101'), 'amount' => 5_000_000]);

        return new Laporan;
    }

    public function test_balance_sheet_stays_balanced_in_second_year_without_closing_entry(): void
    {
        $l = $this->duaTahun();
        $lama = $l->neraca($this->tgl('2025-12-31'));
        $this->assertTrue($lama['seimbang']);
        $this->assertSame([130_000_000, 30_000_000], [$lama['total']['aset'], $lama['total']['laba']]);

        $baru = $l->neraca($this->tgl('2026-12-31'));
        $this->assertTrue($baru['seimbang']);
        // kas 135 jt + kendaraan 40 jt - penyusutan 8 jt = 167 jt; pinjaman 25 jt; modal 100 + ditahan 30 + laba 12
        $this->assertSame(['aset' => 167_000_000, 'kewajiban' => 25_000_000, 'ekuitas' => 142_000_000, 'laba' => 12_000_000], $baru['total']);
        $ditahan = collect($baru['baris'])->first(fn ($b) => $b['sel'][0] === '3103 Laba ditahan');
        $this->assertSame(30_000_000, $ditahan['sel'][1]);
    }

    public function test_trial_balance_and_ledger_follow_the_fiscal_year(): void
    {
        $l = $this->duaTahun();
        $n = $l->neracaSaldo($this->tgl('2026-01-01'), $this->tgl('2026-12-31'));
        $this->assertTrue($n['seimbang']);
        $baris = collect($n['baris'])->keyBy(fn ($b) => $b['sel'][0]);
        $this->assertSame([0, 30_000_000, 0, 0, 0, 30_000_000], array_slice($baris['3103 Laba ditahan']['sel'], 1));
        $this->assertSame([0, 0, 0, 20_000_000, 0, 20_000_000], array_slice($baris['4101 Penjualan']['sel'], 1));

        // Mulai tengah tahun: saldo awal pendapatan hanya dari tahun yang sama.
        $n = $l->neracaSaldo($this->tgl('2026-04-01'), $this->tgl('2026-04-30'));
        $this->assertTrue($n['seimbang']);
        $this->assertSame(20_000_000, collect($n['baris'])->keyBy(fn ($b) => $b['sel'][0])['4101 Penjualan']['sel'][2]);

        $ledger = fn (string $code, string $a, string $b) => $l->bukuBesar(Account::where('code', $code)->sole(), $this->tgl($a), $this->tgl($b));
        $this->assertSame(130_000_000, $ledger('1102', '2026-01-01', '2026-12-31')['total']['akhir']);
        $this->assertSame(30_000_000, $ledger('3103', '2026-01-01', '2026-12-31')['total']['akhir']);
        $this->assertSame(20_000_000, $ledger('4101', '2025-01-01', '2026-12-31')['total']['akhir']); // dibatasi satu tahun buku
    }

    public function test_profit_and_loss_and_cash_flow(): void
    {
        $l = $this->duaTahun();
        $lr = $l->labaRugi($this->tgl('2026-01-01'), $this->tgl('2026-12-31'))['total'];
        $this->assertSame([20_000_000, 8_000_000, 12_000_000], [$lr['pendapatan'], $lr['beban'], $lr['laba']]);

        $this->assertSame(['operasi' => 30_000_000, 'investasi' => -40_000_000, 'pendanaan' => 0, 'awal' => 100_000_000, 'akhir' => 90_000_000],
            $l->arusKas($this->tgl('2025-01-01'), $this->tgl('2025-12-31'))['total']);
        $kas = $l->arusKas($this->tgl('2026-01-01'), $this->tgl('2026-12-31'))['total'];
        $this->assertSame(['operasi' => 20_000_000, 'investasi' => 0, 'pendanaan' => 25_000_000, 'awal' => 90_000_000, 'akhir' => 135_000_000], $kas);
        $this->assertSame($kas['akhir'], $l->saldoKas($this->tgl('2026-12-31'))->sum());
        // Rentang yang dimulai sebelum tanggal mulai: saldo awal bukan arus kas.
        $this->assertSame(100_000_000, $l->arusKas($this->tgl('2024-01-01'), $this->tgl('2025-12-31'))['total']['awal']);
    }

    public function test_voided_documents_leave_no_trace_in_totals(): void
    {
        $j = $this->catat('kas', $this->dataKas('in', '2026-05-01', ['4101' => 9_000]));
        $this->post("/dokumen/kas/{$j->id}/batalkan", ['reason' => 'Dobel']);
        $n = (new Laporan)->neraca($this->tgl('2026-12-31'));
        $this->assertSame([0, 0, true], [$n['total']['aset'], $n['total']['laba'], $n['seimbang']]);
    }

    public function test_pages_print_csv_and_strange_input(): void
    {
        $this->duaTahun();
        foreach (array_keys(LaporanController::DAFTAR) as $nama) {
            foreach (['', '/cetak', '/csv'] as $akhir) {
                $this->get("/laporan/$nama$akhir?from=2026-01-01&to=2026-12-31")->assertOk();
            }
            $this->get("/laporan/$nama?from[]=x&to=2026-99-99")->assertOk();
            $this->get("/laporan/$nama?from=2026-12-31&to=2026-01-01")->assertOk();
        }
        $this->assertStringContainsString('"Total kewajiban dan ekuitas",167000000', $this->get('/laporan/neraca/csv?to=2026-12-31')->streamedContent());
        $this->get('/laporan/rahasia')->assertNotFound();
        $this->get('/laporan/buku-besar?account_id=999999')->assertNotFound();
        $this->get('/dokumen/kas/999999')->assertNotFound();
        $this->get('/dokumen/faktur')->assertNotFound();
        $this->get('/dokumen/kas?q[]=x&status=aneh&from=besok')->assertOk();
    }

    public function test_dashboard_and_nightly_check(): void
    {
        $this->duaTahun();
        $this->get('/')->assertOk()->assertSee('Rp 135.000.000')->assertSee('Februari 2026');
        $this->artisan('app:periksa')->assertSuccessful();
        $this->get('/')->assertDontSee('tidak cocok');

        $this->periksaDiAkhir = false;
        DB::table('journal_lines')->where('credit', 8_000_000)->update(['credit' => 7_999_999]);
        $this->artisan('app:periksa')->assertFailed();
        $this->get('/')->assertSee('tidak cocok')->assertSee('tidak seimbang');
        $this->actingAs($this->viewer)->get('/')->assertOk()->assertDontSee('tidak cocok');
    }
}
