<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\CashEntry;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Models\ManualJournal;
use App\Models\OpeningEntry;
use App\Models\Period;
use App\Models\Setting;
use App\Models\User;
use App\Services\ProsesDokumen;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DokumenTest extends TestCase
{
    /** @return array<string, array{0: int, 1: int}> */
    private function isi(Journal $jurnal): array
    {
        return $jurnal->lines()->with('account')->get()->mapWithKeys(fn ($l) => [$l->account->code => [$l->debit, $l->credit]])->all();
    }

    public function test_journal_goes_from_draft_to_posted_to_void_to_copy(): void
    {
        $data = $this->dataJurnal('2026-03-10', ['6101' => [5_000_000, 0], '2106' => [0, 5_000_000]]);
        $data['lines'][] = ['account_id' => '', 'debit' => '', 'credit' => '']; // baris kosong di akhir diabaikan
        $this->actingAs($this->finance)->post('/dokumen/jurnal-umum', $data)->assertSessionHasNoErrors();
        $j = ManualJournal::sole();
        $url = "/dokumen/jurnal-umum/{$j->id}";
        $this->assertTrue($j->isDraft());
        $this->assertNull($j->number);
        $this->assertSame(0, Journal::count());
        $this->get($url)->assertOk()->assertSee('Draf');

        $this->post("$url/berlakukan")->assertRedirect($url);
        $this->post("$url/berlakukan")->assertSessionHasErrors('dokumen'); // tekan dua kali
        $this->assertSame('JU/2026/03/0001', $j->refresh()->number);
        $this->assertSame(['6101' => [5_000_000, 0], '2106' => [0, 5_000_000]], $this->isi(Journal::sole()));

        $this->put($url, $data)->assertSessionHasErrors('dokumen');
        $this->get("$url/edit")->assertRedirect($url);
        $this->delete($url)->assertSessionHas('error');

        $this->post("$url/batalkan", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("$url/batalkan", ['reason' => 'Salah akun'])->assertSessionHasNoErrors();
        $this->post("$url/batalkan", ['reason' => 'Lagi'])->assertSessionHasErrors('dokumen');
        $balik = Journal::whereNotNull('reverses_id')->sole();
        $this->assertSame(['JU/2026/03/0001-BATAL', '2026-03-10'], [$balik->number, $balik->date->toDateString()]);
        $this->assertSame(['6101' => [0, 5_000_000], '2106' => [5_000_000, 0]], $this->isi($balik));
        $this->get($url)->assertSee('Salah akun')->assertSee('Rina');

        $this->post("$url/salin")->assertRedirect();
        $baru = ManualJournal::latest('id')->first();
        $this->assertTrue($baru->isDraft());
        $this->assertSame([null, null, $j->id, 2], [$baru->number, $baru->void_reason, $baru->copied_from_id, $baru->lines()->count()]);
        $this->post("/dokumen/jurnal-umum/{$baru->id}/berlakukan");
        $this->assertSame('JU/2026/03/0002', $baru->fresh()->number);
        $this->assertSame(['dibuat', 'diberlakukan', 'dibatalkan'], ActivityLog::where('subject_type', 'manual_journals')->where('subject_id', $j->id)->pluck('action')->all());
    }

    public function test_rejected_posting_keeps_the_draft(): void
    {
        $tolak = function (array $data, string $pesan) {
            $jumlah = ManualJournal::count();
            $this->actingAs($this->finance)->post('/dokumen/jurnal-umum', $data + ['post' => 1])->assertSessionHasErrors();
            $this->assertStringContainsString($pesan, implode(' ', session('errors')->all()));
            $this->assertSame([$jumlah + 1, 0], [ManualJournal::count(), Journal::count()]);
            $this->get('/dokumen/jurnal-umum/'.ManualJournal::max('id').'/edit')->assertOk();
        };
        $tolak($this->dataJurnal('2026-03-10', ['6101' => [100, 0], '2106' => [0, 90]]), 'belum sama');
        $tolak($this->dataJurnal('2025-12-31', ['6101' => [100, 0], '2106' => [0, 100]]), 'sebelum pembukuan dimulai');
        Period::create(['month' => '2026-01', 'closed_by' => $this->admin->id, 'closed_at' => now()]);
        $tolak($this->dataJurnal('2026-01-31', ['6101' => [100, 0], '2106' => [0, 100]]), 'sudah ditutup');
    }

    public function test_form_rejects_wrong_accounts_and_amounts(): void
    {
        $this->actingAs($this->finance);
        Account::where('code', '6104')->update(['is_active' => false]);
        foreach (['2100' => 'induk', '1201' => 'kendali', '6104' => 'nonaktif'] as $code => $sebab) {
            $this->post('/dokumen/jurnal-umum', $this->dataJurnal('2026-03-10', [$code => [100, 0], '2106' => [0, 100]]))->assertSessionHasErrors('lines.0.account_id', null, 'default');
        }
        $this->post('/dokumen/jurnal-umum', $this->dataJurnal('2026-03-10', ['6101' => [100, 100], '2106' => [0, 100]]))->assertSessionHasErrors('lines.0.debit');
        $this->post('/dokumen/jurnal-umum', $this->dataJurnal('2026-03-10', ['6101' => [-100, 0], '2106' => [0, 100]]))->assertSessionHasErrors('lines.0.debit');
        $this->post('/dokumen/jurnal-umum', $this->dataJurnal('2026-03-10', ['6101' => [1_000_000_000_000_000, 0], '2106' => [0, 100]]))->assertSessionHasErrors('lines.0.debit');
        $this->post('/dokumen/jurnal-umum', ['date' => '2062-03-10', 'lines' => 'x'])->assertSessionHasErrors(['date', 'lines']);
        $this->post('/dokumen/kas', $this->dataKas('in', '2026-03-10', ['1101' => 100]))->assertSessionHasErrors('lines.0.account_id'); // pindah kas lewat transfer
        $this->post('/dokumen/kas', $this->dataKas('in', '2026-03-10', ['4101' => 100], '6101'))->assertSessionHasErrors('cash_account_id');
        $this->assertSame([0, 0], [ManualJournal::count(), CashEntry::count()]);
    }

    public function test_account_deactivated_after_draft_blocks_posting_but_not_voiding(): void
    {
        $berlaku = $this->catat('jurnal-umum', $this->dataJurnal('2026-03-10', ['6104' => [100, 0], '2106' => [0, 100]]));
        $this->post('/dokumen/jurnal-umum', $this->dataJurnal('2026-03-10', ['6104' => [100, 0], '2106' => [0, 100]]));
        Account::where('code', '6104')->update(['is_active' => false]);
        $this->post('/dokumen/jurnal-umum/'.ManualJournal::max('id').'/berlakukan')->assertSessionHasErrors(['lines' => '6104 Transportasi sudah nonaktif.']);
        $this->post("/dokumen/jurnal-umum/{$berlaku->id}/batalkan", ['reason' => 'Dobel'])->assertSessionHasNoErrors();
        $this->assertTrue($berlaku->fresh()->isVoid());
    }

    public function test_cash_in_out_transfer_and_negative_warning(): void
    {
        $masuk = $this->catat('kas', $this->dataKas('in', '2026-02-01', ['4101' => 10_000_000, '7101' => 5_000]));
        $this->assertSame(['KM/2026/02/0001', 10_005_000], [$masuk->number, $masuk->total]);
        $this->assertSame(['1102' => [10_005_000, 0], '4101' => [0, 10_000_000], '7101' => [0, 5_000]], $this->isi($masuk->journals()->sole()));

        $keluar = $this->catat('kas', $this->dataKas('out', '2026-02-02', ['6102' => 2_000_000, '6103' => 500_000]));
        $this->assertSame('KK/2026/02/0001', $keluar->number);
        $this->assertSame(['6102' => [2_000_000, 0], '6103' => [500_000, 0], '1102' => [0, 2_500_000]], $this->isi($keluar->journals()->sole()));

        $tf = ['date' => '2026-02-03', 'from_id' => $this->akun('1102'), 'to_id' => $this->akun('1101'), 'amount' => 1_000_000, 'fee' => 6_500, 'fee_account_id' => $this->akun('8101')];
        $this->post('/dokumen/transfer', ['to_id' => $tf['from_id']] + $tf)->assertSessionHasErrors('to_id');
        $this->post('/dokumen/transfer', ['fee_account_id' => ''] + $tf)->assertSessionHasErrors('fee_account_id');
        $t = $this->catat('transfer', $tf);
        $this->assertSame(['1101' => [1_000_000, 0], '8101' => [6_500, 0], '1102' => [0, 1_006_500]], $this->isi($t->journals()->sole()));
        $this->assertNull(session('warning'));

        $this->catat('kas', $this->dataKas('out', '2026-02-04', ['6102' => 1_500_000], '1101'));
        $this->assertStringContainsString('Kas kecil -Rp 500.000', session('warning'));

        foreach (["kas/{$masuk->id}", "kas/{$keluar->id}", "transfer/{$t->id}"] as $path) {
            $this->get("/dokumen/$path")->assertOk();
            $this->get("/dokumen/$path/cetak")->assertOk()->assertSee('Terbilang');
        }
        $csv = $this->get('/dokumen/kas/csv?arah=out')->streamedContent();
        $this->assertStringContainsString('KK/2026/02/0001', $csv);
        $this->assertStringNotContainsString('KM/2026/02/0001', $csv);
        $this->get('/cari?q=maju')->assertSee('KM/2026/02/0001');
        $this->get('/cari?q=%25')->assertDontSee('KM/2026/02/0001');
    }

    public function test_opening_balance_is_balanced_by_equity_and_only_one_is_active(): void
    {
        $data = ['lines' => [
            ['account_id' => $this->akun('1102'), 'tetap' => 1, 'debit' => 50_000_000, 'credit' => ''],
            ['account_id' => $this->akun('2201'), 'tetap' => 1, 'debit' => '', 'credit' => 20_000_000],
            ['account_id' => $this->akun('1503'), 'tetap' => 1, 'debit' => '0', 'credit' => ''],
        ]];
        $pl = ['lines' => [['account_id' => $this->akun('4101'), 'credit' => 100]]];
        $this->actingAs($this->finance)->post('/dokumen/saldo-awal', $pl)->assertSessionHasErrors('lines.0.account_id');

        $s = $this->catat('saldo-awal', $data);
        $this->assertSame(['SA/2025/12/0001', '2025-12-31'], [$s->number, $s->date->toDateString()]);
        $this->assertSame(['1102' => [50_000_000, 0], '2201' => [0, 20_000_000], '3199' => [0, 30_000_000]], $this->isi($s->journals()->sole()));
        $this->get('/dokumen/saldo-awal')->assertSee('Rp 30.000.000');

        $this->post('/dokumen/saldo-awal', $data + ['post' => 1])->assertSessionHasErrors('lines');
        $this->post("/dokumen/saldo-awal/{$s->id}/batalkan", ['reason' => 'Salah angka']);
        $this->post('/dokumen/saldo-awal/'.OpeningEntry::max('id').'/berlakukan')->assertSessionHasNoErrors();
        $this->assertSame(1, OpeningEntry::posted()->count());
    }

    public function test_midyear_opening_may_include_profit_and_loss(): void
    {
        Setting::put('start_date', '2026-07-01');
        $s = $this->catat('saldo-awal', ['lines' => [
            ['account_id' => $this->akun('1102'), 'debit' => 9_000], ['account_id' => $this->akun('4101'), 'credit' => 12_000], ['account_id' => $this->akun('6101'), 'debit' => 3_000],
        ]]);
        $this->assertSame('2026-06-30', $s->date->toDateString());
        $this->get('/laporan/neraca?to=2026-07-01')->assertOk()->assertDontSee('tidak seimbang')->assertSee('9.000');
    }

    public function test_void_after_period_closed_is_dated_today_and_old_report_stays(): void
    {
        $j = $this->catat('kas', $this->dataKas('in', '2026-01-15', ['4101' => 7_000]));
        $this->post('/periode', ['month' => '2026-02'])->assertSessionHas('error');
        $this->post('/periode', ['month' => '2026-01'])->assertSessionHas('success');
        $this->post('/periode', ['month' => '2026-01'])->assertSessionHas('error'); // tekan dua kali
        $this->assertSame(['2026-01'], Period::pluck('month')->all());

        $this->post("/dokumen/kas/{$j->id}/batalkan", ['reason' => 'Salah catat'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-23', $j->fresh()->reversal_date->toDateString());
        $this->get('/laporan/laba-rugi?from=2026-01-01&to=2026-01-31')->assertSee('7.000');
        $this->get('/laporan/laba-rugi?from=2026-01-01&to=2026-12-31')->assertDontSee('7.000');

        $this->actingAs($this->admin)->delete('/periode', ['month' => '2026-01'])->assertSessionHas('success');
        $this->assertSame(0, Period::count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'dibuka', 'subject_label' => '2026-01']);
    }

    public function test_running_month_cannot_be_closed(): void
    {
        Setting::put('start_date', '2026-12-01');
        $this->actingAs($this->finance)->get('/periode')->assertSee('Belum ada bulan');
        $this->post('/periode', ['month' => '2026-12'])->assertSessionHas('error');
        $this->assertSame(0, Period::count());
    }

    public function test_memo_and_attachments_can_change_after_posting(): void
    {
        Storage::fake('local');
        $j = $this->catat('kas', $this->dataKas('in', '2026-01-15', ['4101' => 7_000]));
        $url = "/dokumen/kas/{$j->id}";
        $this->put("$url/keterangan", ['memo' => 'Lunas tunai', 'total' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['Lunas tunai', 7_000], [$j->fresh()->memo, $j->fresh()->total]);

        $this->post("$url/lampiran", ['file' => UploadedFile::fake()->create('a.html', 5, 'text/html')])->assertSessionHasErrors('file');
        $this->post("$url/lampiran", ['file' => UploadedFile::fake()->create('besar.pdf', 10_241, 'application/pdf')])->assertSessionHasErrors('file');
        $this->post("$url/lampiran", ['file' => UploadedFile::fake()->image('nota.jpg')])->assertSessionHasNoErrors();
        $a = Attachment::sole();
        Storage::disk('local')->assertExists($a->path);
        $this->get($url)->assertSee('nota.jpg');
        $this->get("/lampiran/{$a->id}")->assertOk();
        $gudang = User::factory()->role('warehouse')->create();
        $this->actingAs($gudang)->get("/lampiran/{$a->id}")->assertForbidden();
        $this->actingAs($this->viewer)->delete("/lampiran/{$a->id}")->assertForbidden();
        $this->actingAs($this->finance)->delete("/lampiran/{$a->id}")->assertSessionHas('success');
        Storage::disk('local')->assertMissing($a->path);
    }

    public function test_journals_are_immutable(): void
    {
        $this->catat('kas', $this->dataKas('in', '2026-01-15', ['4101' => 7_000]));
        foreach ([fn () => Journal::first()->update(['memo' => 'x']), fn () => Journal::first()->delete(), fn () => JournalLine::first()->update(['debit' => 1])] as $ubah) {
            try {
                $ubah();
                $this->fail('Jurnal seharusnya tidak bisa diubah.');
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_control_account_is_rejected_by_the_service_too(): void
    {
        $j = ManualJournal::create(['date' => '2026-03-01', 'status' => 'draft', 'created_by' => $this->finance->id]);
        $j->lines()->createMany([['account_id' => $this->akun('1201'), 'debit' => 5, 'credit' => 0], ['account_id' => $this->akun('4101'), 'debit' => 0, 'credit' => 5]]);
        $this->expectExceptionMessage('hanya diisi otomatis');
        app(ProsesDokumen::class)->berlakukan($j, $this->finance);
    }
}
