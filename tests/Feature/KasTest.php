<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Attachment;
use App\Models\CashCategory;
use App\Models\CashEntry;
use App\Models\Contact;
use App\Models\Reimbursement;
use App\Services\Laporan;
use App\Support\BawaanKas;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class KasTest extends TestCase
{
    private function keperluan(string $nama): string
    {
        return 'k'.CashCategory::where('name', $nama)->valueOrFail('id');
    }

    private function jurnal($dokumen): array
    {
        return $dokumen->journals()->with('lines.account')->first()->lines->map(fn ($l) => [$l->account->code, $l->debit, $l->credit])->all();
    }

    private function reimburse(array $lain = []): Reimbursement
    {
        return $this->catat('reimburse', $lain + ['date' => '2026-01-10', 'party' => 'Joko', 'lines' => [['pilih' => $this->keperluan('Bensin, parkir, dan tol'), 'amount' => 50_000], ['pilih' => $this->keperluan('Makan dan minum'), 'amount' => 30_000, 'memo' => 'Rapat']]]);
    }

    private function saldo(string $kunci): int
    {
        return (new Laporan)->saldoAkun(Account::system($kunci));
    }

    public function test_payment_only_needs_a_purpose_and_an_amount(): void
    {
        Storage::fake('local');
        $kas = $this->catat('kas', ['direction' => 'out', 'date' => '2026-01-05', 'cash_account_id' => $this->akun('1101'), 'lampiran' => UploadedFile::fake()->image('nota.jpg'),
            'lines' => [['pilih' => $this->keperluan('Bensin, parkir, dan tol'), 'amount' => 50_000], ['pilih' => 'a'.$this->akun('6105'), 'amount' => 20_000], ['pilih' => '', 'amount' => '']]]);
        $this->assertSame([['6104', 50_000, 0], ['6105', 20_000, 0], ['1101', 0, 70_000]], $this->jurnal($kas));
        $this->assertSame([CashCategory::where('name', 'Bensin, parkir, dan tol')->value('id'), null], $kas->lines()->pluck('cash_category_id')->all());
        $this->assertSame('nota.jpg', Attachment::where('document_type', 'cash_entry')->where('document_id', $kas->id)->sole()->name);
        $this->get("/dokumen/kas/{$kas->id}")->assertOk()->assertSee('Bensin, parkir, dan tol');

        $masuk = $this->catat('kas', ['direction' => 'in', 'date' => '2026-01-06', 'cash_account_id' => $this->akun('1102'), 'lines' => [['pilih' => $this->keperluan('Setoran modal'), 'amount' => 1_000_000]]]);
        $this->assertSame([['1102', 1_000_000, 0], ['3101', 0, 1_000_000]], $this->jurnal($masuk));
    }

    public function test_wrong_choices_are_rejected_and_kept_on_screen(): void
    {
        $dasar = ['direction' => 'out', 'date' => '2026-01-05', 'cash_account_id' => $this->akun('1101')];
        $this->actingAs($this->finance);
        foreach (['', 'k999', 'x1', 'a'] as $pilih) {
            $this->post('/dokumen/kas', $dasar + ['lines' => [['pilih' => $pilih, 'amount' => 5]]])->assertSessionHasErrors(['lines.0.account_id' => 'Pilih uangnya untuk apa.']);
        }
        $this->post('/dokumen/kas', $dasar + ['lines' => [['pilih' => 'a'.Account::system('reimburse')->id, 'amount' => 5]]])->assertSessionHasErrors('lines.0.account_id'); // akun kendali
        $this->post('/dokumen/kas', $dasar + ['lampiran' => UploadedFile::fake()->create('x.exe', 5), 'lines' => [['pilih' => $this->keperluan('Sewa'), 'amount' => 5]]])->assertSessionHasErrors('lampiran');
        $this->assertSame(0, CashEntry::count());

        $this->from('/dokumen/kas/baru?arah=out')->followingRedirects()->post('/dokumen/kas', ['cash_account_id' => ''] + $dasar + ['lines' => [['pilih' => $this->keperluan('Sewa'), 'amount' => 777]]])->assertOk()->assertSee('777');
        // Draf bisa dibuka lagi dengan pilihannya.
        $this->post('/dokumen/kas', $dasar + ['lines' => [['pilih' => $this->keperluan('Sewa'), 'amount' => 5]]])->assertSessionHasNoErrors();
        $this->get('/dokumen/kas/'.CashEntry::sole()->id.'/edit')->assertOk()->assertSee($this->keperluan('Sewa'));
    }

    public function test_menu_separates_payments_and_receipts(): void
    {
        $keluar = $this->catat('kas', $this->dataKas('out', '2026-01-05', ['6102' => 100]));
        $masuk = $this->catat('kas', $this->dataKas('in', '2026-01-05', ['4101' => 900]));
        $this->get('/'); // habiskan pesan berhasil dari catatan terakhir
        $this->get('/dokumen/kas?arah=out')->assertOk()->assertSee('<h1 class="text-2xl font-semibold tracking-tight">Pembayaran</h1>', false)->assertSee($keluar->number)->assertDontSee($masuk->number)->assertDontSee('Catat penerimaan');
        $this->get('/dokumen/kas?arah=in')->assertOk()->assertSee($masuk->number)->assertDontSee('Catat pembayaran');
        $this->get('/dokumen/kas')->assertOk()->assertSee($keluar->number)->assertSee($masuk->number);
    }

    public function test_bank_history_shows_every_movement_with_a_running_balance(): void
    {
        $this->catat('saldo-awal', $this->dataJurnal('2025-12-31', ['1102' => [1_000, 0]]));
        $c = Contact::create(['code' => 'C', 'name' => 'Toko Maju', 'is_customer' => true, 'is_active' => true]);
        $f = $this->catat('faktur-jual', ['contact_id' => $c->id, 'date' => '2026-01-04', 'lines' => [['account_id' => $this->akun('4101'), 'description' => 'Jasa', 'qty' => '1', 'price' => '500']]]);
        $tp = $this->catat('terima-pembayaran', ['contact_id' => $c->id, 'date' => '2026-01-05', 'cash_account_id' => $this->akun('1102'), 'amount' => 500, 'lines' => [['invoice_id' => $f->id, 'amount' => 500]]]);
        $kas = $this->catat('kas', $this->dataKas('out', '2026-01-06', ['6102' => 200]));
        $this->catat('transfer', ['date' => '2026-01-07', 'from_id' => $this->akun('1102'), 'to_id' => $this->akun('1101'), 'amount' => 300]);

        $r = (new Laporan)->riwayatKas(Account::find($this->akun('1102')), CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-01-31'));
        $this->assertSame([1_000, 1_500, 1_300, 1_000, 1_000], array_map(fn ($b) => end($b['sel']), $r['baris']));
        $this->assertSame(['05/01/2026', $tp->number, 'Toko Maju', 'Piutang usaha', 500, null, 1_500], $r['baris'][1]['sel']);
        $this->assertSame([$kas->number, 'CV Maju', 'Sewa', null, 200], array_slice($r['baris'][2]['sel'], 1, 5));
        $this->assertSame(['masuk' => 500, 'keluar' => 500, 'akhir' => 1_000], $r['total']);
        $this->get('/laporan/riwayat-bank?from=2026-01-01')->assertOk()->assertSee('Riwayat Bank')->assertSee('Toko Maju'); // rekening tersering
        foreach (['/cetak', '/csv', '/csv?format=xlsx'] as $u) {
            $this->get('/laporan/riwayat-bank'.$u)->assertOk();
        }
        $this->get('/laporan/riwayat-bank?account_id='.$this->akun('6102'))->assertNotFound();
        $this->get('/')->assertOk();
    }

    public function test_reimburse_is_a_debt_until_it_is_paid_once(): void
    {
        $r = $this->reimburse();
        $this->assertSame([['6104', 50_000, 0], ['6199', 30_000, 0], [Account::system('reimburse')->code, 0, 80_000]], $this->jurnal($r));
        $this->assertSame([80_000, 'Belum diganti'], [$this->saldo('reimburse'), $r->keadaan()]);
        $this->get('/')->assertSee('Reimburse belum diganti')->assertSee('Rp 80.000');
        $this->get("/dokumen/reimburse/{$r->id}")->assertOk()->assertSee('Bayar Rp 80.000');

        $bayar = ['date' => '2026-01-12', 'cash_account_id' => $this->akun('1101')];
        $this->post("/reimburse/{$r->id}/bayar", ['date' => '2026-01-09'] + $bayar)->assertSessionHasErrors('date');
        $this->post("/reimburse/{$r->id}/bayar", ['cash_account_id' => $this->akun('6101')] + $bayar)->assertSessionHasErrors('cash_account_id');
        $this->post("/reimburse/{$r->id}/bayar", $bayar)->assertSessionHasNoErrors();
        $kas = CashEntry::sole();
        $this->assertSame(['Joko', 80_000, 'posted'], [$kas->party, $kas->total, $kas->status]);
        $this->assertSame([[Account::system('reimburse')->code, 80_000, 0], ['1101', 0, 80_000]], $this->jurnal($kas));
        $this->assertSame([0, 'Sudah diganti'], [$this->saldo('reimburse'), $r->fresh()->keadaan()]);
        $this->post("/reimburse/{$r->id}/bayar", $bayar)->assertSessionHasErrors('date'); // tidak bisa dua kali
        $this->assertSame(1, CashEntry::count());
        $this->get('/')->assertDontSee('Reimburse belum diganti');
        $this->get("/dokumen/kas/{$kas->id}")->assertOk()->assertSee($r->number);
        $this->post("/dokumen/kas/{$kas->id}/salin")->assertRedirect("/dokumen/reimburse/{$r->id}");

        $this->post("/dokumen/reimburse/{$r->id}/batalkan", ['reason' => 'coba'])->assertSessionHasErrors('dokumen');
        $this->post("/dokumen/kas/{$kas->id}/batalkan", ['reason' => 'Salah rekening'])->assertSessionHasNoErrors();
        $this->assertSame(80_000, $this->saldo('reimburse'));
        $this->post("/reimburse/{$r->id}/bayar", ['cash_account_id' => $this->akun('1102')] + $bayar)->assertSessionHasNoErrors();
        $this->post('/dokumen/kas/'.CashEntry::latest('id')->value('id').'/batalkan', ['reason' => 'Batal'])->assertSessionHasNoErrors();
        $this->post("/dokumen/reimburse/{$r->id}/batalkan", ['reason' => 'Batal'])->assertSessionHasNoErrors();
        $this->post("/reimburse/{$r->id}/bayar", $bayar)->assertSessionHasErrors('date');
        $this->assertSame(0, $this->saldo('reimburse'));
        foreach (['', '/csv', "/{$r->id}/cetak", '?bayar=belum'] as $u) {
            $this->get("/dokumen/reimburse$u")->assertOk();
        }
        $this->post('/dokumen/reimburse', ['date' => '2026-01-10', 'lines' => [['pilih' => $this->keperluan('Sewa'), 'amount' => 1]]])->assertSessionHasErrors(['party' => 'Isi siapa yang menalangi.']);
    }

    public function test_purposes_are_managed_by_bookkeepers(): void
    {
        $this->actingAs($this->finance)->post('/keperluan-kas', ['name' => 'Donasi', 'direction' => 'out', 'account_id' => $this->akun('6199')])->assertSessionHasNoErrors();
        $k = CashCategory::where('name', 'Donasi')->sole();
        $this->post('/keperluan-kas', ['name' => 'Donasi', 'direction' => 'out', 'account_id' => $this->akun('6199')])->assertSessionHasErrors('name');
        $this->post('/keperluan-kas', ['name' => 'Kas', 'direction' => 'out', 'account_id' => $this->akun('1101')])->assertSessionHasErrors('account_id');
        $this->put("/keperluan-kas/{$k->id}", ['name' => 'Sumbangan', 'account_id' => $this->akun('6106'), 'is_active' => 1])->assertSessionHasNoErrors();
        $this->reimburse(['lines' => [['pilih' => "k{$k->id}", 'amount' => 10]]]);
        $this->delete("/keperluan-kas/{$k->id}")->assertSessionHas('error');
        $this->put("/keperluan-kas/{$k->id}", ['name' => 'Sumbangan', 'account_id' => $this->akun('6106')]);
        $this->get('/dokumen/kas/baru?arah=out')->assertOk()->assertDontSee('Sumbangan');
        foreach (['/keperluan-kas', '/keperluan-kas/baru?arah=in', "/keperluan-kas/{$k->id}/edit", '/dokumen/reimburse/baru', '/dokumen/kas/baru?arah=in', '/dokumen/jurnal-umum/baru'] as $u) {
            $this->get($u)->assertOk();
        }
        $this->actingAs($this->viewer)->get('/keperluan-kas')->assertForbidden();
        $this->get('/dokumen/reimburse')->assertOk();
        $this->post('/reimburse/1/bayar')->assertForbidden();
    }

    /** Di server, daftar akun sudah ada dan mungkin sudah diubah sebelum pembaruan ini. */
    public function test_defaults_fit_an_existing_chart_of_accounts(): void
    {
        CashCategory::query()->delete();
        Account::where('system_key', 'reimburse')->delete();
        Account::create(['code' => '2107', 'name' => 'Punya sendiri', 'group' => 'utang_lancar']);
        Account::where('code', '6104')->update(['is_active' => false]);
        BawaanKas::pasang();
        BawaanKas::pasang();
        $this->assertSame('2108', Account::system('reimburse')->code);
        $this->assertFalse(CashCategory::where('name', 'Bensin, parkir, dan tol')->exists());
        $this->assertSame(1, CashCategory::where('name', 'Sewa')->count());
    }
}
