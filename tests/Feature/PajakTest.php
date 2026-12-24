<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Jenis;
use App\Models\Setting;
use App\Models\Tax;
use App\Models\Warehouse;
use App\Services\FormulirDokumen;
use App\Services\Laporan;
use App\Services\LaporanDagang;
use App\Services\Pemeriksaan;
use App\Services\ProsesDokumen;
use App\Services\Sisa;
use App\Support\Nilai;
use App\Support\Sisi;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PajakTest extends TestCase
{
    private Tax $sebagian; // 12% dari 11/12, efektif 11%

    private Tax $penuh; // 12%

    private Item $barang;

    private Contact $pelanggan;

    private Contact $pemasok;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->sebagian, $this->penuh] = Tax::orderBy('id')->get()->all();
        $this->barang = Item::create(['code' => 'B', 'name' => 'Barang', 'unit' => 'pcs', 'category_id' => ItemCategory::value('id'), 'is_active' => true]);
        $this->pelanggan = Contact::create(['code' => 'C', 'name' => 'Pelanggan', 'npwp' => '01.234', 'is_customer' => true, 'is_active' => true]);
        $this->pemasok = Contact::create(['code' => 'S', 'name' => 'Pemasok', 'is_supplier' => true, 'is_active' => true]);
    }

    private function nyalakan(array $lain = []): void
    {
        $this->actingAs($this->finance)->put('/pajak', $lain + ['ppn_aktif' => 1, 'ppn_bawaan' => $this->sebagian->id, 'ppn_uang_muka' => 1])->assertSessionHasNoErrors();
    }

    private function faktur(Sisi $sisi, array $baris, array $lain = [], string $tanggal = '2026-01-10'): Model
    {
        return $this->catat($sisi->jual() ? 'faktur-jual' : 'faktur-beli', $lain + ['contact_id' => ($sisi->jual() ? $this->pelanggan : $this->pemasok)->id, 'date' => $tanggal, 'warehouse_id' => Warehouse::value('id'),
            'lines' => array_map(fn ($b) => ['item_id' => $this->barang->id, 'qty' => (string) $b[0], 'price' => (string) $b[1], 'tax_id' => $b[2]?->id], $baris)]);
    }

    private function saldo(string $kunci): int
    {
        return (new Laporan)->saldoAkun(Account::system($kunci));
    }

    public function test_tax_math_exclusive_inclusive_and_mixed(): void
    {
        $this->assertSame([110_000, 120_000, 916_667], [$this->sebagian->dari(1_000_000), $this->penuh->dari(1_000_000), $this->sebagian->dasar(1_000_000)]);
        $this->assertSame(110_000, $this->sebagian->terkandung(1_110_000));
        $semua = Tax::all();
        $b = fn (int $harga, ?Tax $t) => ['qty' => '1', 'price' => (string) $harga, 'discount' => null, 'tax_id' => $t?->id];

        // Pajak dihitung dari total per tarif, bukan per baris: 3 × 5 = 15, 11% = 1,65 menjadi 2.
        [$baris, $j] = Nilai::hitung([$b(5, $this->sebagian), $b(5, $this->sebagian), $b(5, $this->sebagian)], null, false, $semua);
        $this->assertSame([2, 17, 2], [$j['tax_total'], $j['total'], array_sum(array_column($baris, 'tax'))]);

        // Harga termasuk pajak: totalnya tetap sama dengan yang diketik.
        [$baris, $j] = Nilai::hitung([$b(100, $this->sebagian), $b(100, $this->sebagian), $b(33, null)], null, true, $semua);
        $this->assertSame([233, 20], [$j['total'], $j['tax_total']]);
        $this->assertSame(233, array_sum(array_column($baris, 'net')) + array_sum(array_column($baris, 'tax')));

        // Diskon dokumen mengurangi dasar pajak setiap tarif.
        [, $j] = Nilai::hitung([$b(1_000, $this->sebagian), $b(1_000, $this->penuh)], '10%', false, $semua);
        $this->assertSame([99 + 108, 1_800 + 207], [$j['tax_total'], $j['total']]);
    }

    public function test_tax_is_off_until_the_user_turns_it_on(): void
    {
        $f = $this->faktur(Sisi::Beli, [[10, 100, $this->penuh]]);
        $this->assertSame([1_000, 0], [$f->total, $f->tax_total]);
        $this->get('/dokumen/faktur-jual/baru')->assertDontSee('Harga sudah termasuk pajak');
        $this->nyalakan();
        $this->get('/dokumen/faktur-jual/baru')->assertSee('Harga sudah termasuk pajak')->assertSee('PPN 12% (dasar 11/12)');
        $f = $this->faktur(Sisi::Beli, [[10, 100, $this->penuh]]);
        $this->assertSame([1_120, 120], [$f->total, $f->tax_total]);
        $this->actingAs($this->finance)->put('/pajak', [])->assertSessionHasNoErrors();
        $this->get("/dokumen/faktur-beli/{$f->id}")->assertOk()->assertSee('PPN 12% penuh'); // dokumen lama tetap berpajak
        $this->assertDatabaseHas('activity_logs', ['subject_label' => 'Pengaturan PPN', 'user_name' => 'Rina']);
    }

    public function test_invoices_post_tax_to_its_accounts(): void
    {
        $this->nyalakan();
        $this->faktur(Sisi::Beli, [[10, 1_000, $this->sebagian]]);
        $this->assertSame([1_100, 11_100, 10_000], [$this->saldo('vat_in'), $this->saldo('payable'), $this->saldo('inventory')]);
        $f = $this->faktur(Sisi::Jual, [[4, 2_220, $this->sebagian], [1, 500, null]], ['price_includes_tax' => 1]);
        $this->assertSame([9_380, 880], [$f->total, $f->tax_total]);
        $this->assertSame([880, 9_380, 8_500, 5_000], [$this->saldo('vat_out'), $this->saldo('receivable'), $this->saldo('sales'), $this->saldo('cogs')]);
        $this->get("/dokumen/faktur-jual/{$f->id}/cetak")->assertSee('Dasar PPN 12% (dasar 11/12)')->assertSee('7.333')->assertSee('01.234');
    }

    public function test_tax_flows_from_order_and_returns_take_exact_shares(): void
    {
        $this->nyalakan();
        $this->faktur(Sisi::Beli, [[10, 100, null]]);
        $pj = $this->catat('pesanan-jual', ['contact_id' => $this->pelanggan->id, 'date' => '2026-01-11', 'price_includes_tax' => 1, 'lines' => [['item_id' => $this->barang->id, 'qty' => '3', 'price' => '333', 'tax_id' => $this->sebagian->id]]]);
        $this->assertSame([999, 99], [$pj->total, $pj->tax_total]);
        $r = $this->get("/dokumen/faktur-jual/baru?pesanan={$pj->id}")->assertOk();
        $baris = $r->viewData('rows')[0];
        $this->assertSame([(string) $this->sebagian->id, true], [$baris['tax_id'], $r->viewData('document')->price_includes_tax]);
        $f = $this->catat('faktur-jual', ['order_id' => $pj->id, 'contact_id' => $this->pelanggan->id, 'date' => '2026-01-12', 'warehouse_id' => Warehouse::value('id'), 'price_includes_tax' => 1,
            'lines' => [array_intersect_key($baris, array_flip(['order_line_id', 'qty', 'price', 'tax_id']))]]);
        $this->assertSame(999, $f->total);

        $id = $f->lines()->value('id');
        $nilai = [];
        foreach ([1, 2, 3] as $n) {
            $d = $this->catat('retur-jual', ['invoice_id' => $f->id, 'date' => '2026-01-13', 'warehouse_id' => Warehouse::value('id'), 'lines' => [['invoice_line_id' => $id, 'qty' => '1']]]);
            $nilai[] = [$d->total, $d->tax_total];
        }
        $this->assertSame([[333, 33], [333, 33], [333, 33]], $nilai);
        $this->assertSame([0, 0, 0], [$this->saldo('vat_out'), $this->saldo('receivable'), Sisa::satuFaktur($f)]);
    }

    public function test_taxed_deposit_is_reversed_when_used_or_refunded(): void
    {
        $this->nyalakan();
        $umum = ['contact_id' => $this->pelanggan->id, 'cash_account_id' => $this->akun('1102')];
        $dp = $this->catat('terima-pembayaran', $umum + ['date' => '2026-01-05', 'amount' => 1_000, 'deposit_tax_id' => $this->sebagian->id]);
        $this->assertSame([1_000, 99], [$dp->deposit, $dp->deposit_tax]);
        $this->assertSame([901, 99], [$this->saldo('customer_deposit'), $this->saldo('vat_out')]);

        $f = $this->catat('faktur-jual', ['contact_id' => $this->pelanggan->id, 'date' => '2026-01-10', 'lines' => [['account_id' => $this->akun('4101'), 'description' => 'Jasa', 'qty' => '1', 'price' => '5000', 'tax_id' => $this->sebagian->id]]]);
        $this->assertSame(5_550, $f->total);
        $pakai = $this->catat('pakai-saldo-pelanggan', ['invoice_id' => $f->id, 'date' => '2026-01-11', 'lines' => [['payment_id' => $dp->id, 'amount' => 700]]]);
        $this->assertSame([270, 99 + 550 - 69, 4_850], [$this->saldo('customer_deposit'), $this->saldo('vat_out'), Sisa::satuFaktur($f)]);
        $this->catat('pengembalian-pelanggan', $umum + ['date' => '2026-01-12', 'lines' => [['payment_id' => $dp->id, 'amount' => 300]]]);
        $this->assertSame([0, 550], [$this->saldo('customer_deposit'), $this->saldo('vat_out')]);
        $this->post("/dokumen/pakai-saldo-pelanggan/{$pakai->id}/batalkan", ['reason' => 'Salah'])->assertSessionHasNoErrors();
        $this->assertSame([631, 619], [$this->saldo('customer_deposit'), $this->saldo('vat_out')]);

        $rekap = (new LaporanDagang)->ppn(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-01-31'));
        $this->assertSame(619, $rekap['total']['sales']);
        // Tanpa izin di pengaturan, uang muka tidak dikenai pajak.
        $this->put('/pajak', ['ppn_aktif' => 1]);
        $this->assertSame(0, $this->catat('terima-pembayaran', $umum + ['date' => '2026-01-20', 'amount' => 100, 'deposit_tax_id' => $this->sebagian->id])->deposit_tax);
    }

    public function test_tax_report_keeps_closed_months_and_shows_reversal_later(): void
    {
        $this->nyalakan();
        $this->faktur(Sisi::Beli, [[10, 1_000, $this->penuh]], tanggal: '2026-01-05');
        $f = $this->faktur(Sisi::Jual, [[2, 5_000, $this->sebagian]], tanggal: '2026-01-06');
        $rekap = fn (string $a, string $b) => (new LaporanDagang)->ppn(CarbonImmutable::parse($a), CarbonImmutable::parse($b));
        $this->assertSame(['sales' => 1_100, 'purchase' => 1_200, 'selisih' => -100], $rekap('2026-01-01', '2026-01-31')['total']);
        $this->post('/periode', ['month' => '2026-01']);
        $this->post("/dokumen/faktur-jual/{$f->id}/batalkan", ['reason' => 'Batal'])->assertSessionHasNoErrors();
        $this->assertSame(1_100, $rekap('2026-01-01', '2026-01-31')['total']['sales']);
        $this->assertSame(-1_100, $rekap('2026-12-01', '2026-12-31')['total']['sales']);
        $this->assertSame(0, $rekap('2026-01-01', '2026-12-31')['total']['sales']);
        foreach (['', '/cetak', '/csv', '/csv?format=xlsx'] as $u) {
            $this->get('/laporan/rekap-ppn'.$u)->assertOk();
        }
    }

    public function test_rates_are_managed_by_the_user_and_locked_after_use(): void
    {
        $this->actingAs($this->viewer)->get('/pajak')->assertForbidden();
        $this->actingAs($this->finance);
        $data = ['name' => 'PPN 10%', 'rate' => '10', 'base_num' => 1, 'base_den' => 1];
        $this->post('/pajak', ['rate' => '0'] + $data)->assertSessionHasErrors('rate');
        $this->post('/pajak', ['base_num' => 12, 'base_den' => 11] + $data)->assertSessionHasErrors('base_den');
        $this->post('/pajak', $data)->assertSessionHasNoErrors();
        $baru = Tax::where('name', 'PPN 10%')->sole();
        $this->put("/pajak/{$baru->id}", ['rate' => '10.5', 'is_active' => 1] + $data)->assertSessionHasNoErrors();
        $this->nyalakan(['ppn_bawaan' => $baru->id]);
        $this->faktur(Sisi::Beli, [[1, 1_000, $baru]]);
        $this->assertSame(105, $this->saldo('vat_in'));
        $this->put("/pajak/{$baru->id}", ['rate' => '11', 'is_active' => 1] + $data)->assertSessionHasErrors('rate');
        $this->put("/pajak/{$baru->id}", ['rate' => '10.500', 'name' => 'PPN lama'] + $data)->assertSessionHasErrors('is_active'); // masih bawaan
        $this->nyalakan();
        $this->put("/pajak/{$baru->id}", ['name' => 'PPN lama', 'rate' => '10.500'] + $data)->assertSessionHasNoErrors();
        $this->assertFalse($baru->fresh()->is_active);
        $this->delete("/pajak/{$baru->id}")->assertSessionHas('error');
        $this->put('/pajak', ['ppn_aktif' => 1, 'ppn_bawaan' => $baru->id])->assertSessionHasErrors('ppn_bawaan');
        foreach (['/pajak', '/pajak/baru', "/pajak/{$baru->id}/edit"] as $u) {
            $this->get($u)->assertOk();
        }
        // Salinan dokumen lama masih menampilkan tarif yang sudah nonaktif.
        $f = Jenis::FakturBeli->model()::first();
        $this->post("/dokumen/faktur-beli/{$f->id}/salin");
        $this->get('/dokumen/faktur-beli/'.Jenis::FakturBeli->model()::max('id').'/edit')->assertOk()->assertSee('PPN lama');
    }

    public function test_saved_line_without_tax_is_not_given_the_default_again(): void
    {
        $this->nyalakan();
        $this->post('/dokumen/faktur-jual', ['contact_id' => $this->pelanggan->id, 'date' => '2026-01-10', 'warehouse_id' => Warehouse::value('id'), 'lines' => [['item_id' => $this->barang->id, 'qty' => '1', 'price' => '100', 'tax_id' => '']]])->assertSessionHasNoErrors();
        $id = Jenis::FakturJual->model()::max('id');
        $this->assertSame('1', $this->get("/dokumen/faktur-jual/$id/edit")->viewData('rows')[0]['saved']);
    }

    /** Jual beli acak dengan beberapa tarif, harga termasuk pajak, retur, dan uang muka kena pajak. */
    public function test_random_taxed_documents_reconcile(): void
    {
        mt_srand(20261227);
        $this->nyalakan();
        $formulir = app(FormulirDokumen::class);
        $proses = app(ProsesDokumen::class);
        $tarif = [$this->sebagian->id, $this->penuh->id, null];
        $dokumen = [];
        $jumlah = ['berlaku' => 0, 'batal' => 0];
        for ($i = 0; $i < 160; $i++) {
            $sisi = mt_rand(0, 1) ? Sisi::Jual : Sisi::Beli;
            $umum = ['date' => CarbonImmutable::parse('2026-01-01')->addDays($i * 2)->toDateString(), 'contact_id' => ($sisi->jual() ? $this->pelanggan : $this->pemasok)->id, 'warehouse_id' => Warehouse::value('id'), 'cash_account_id' => $this->akun('1102')];
            $faktur = Jenis::dari($sisi, 'faktur')->model()::posted()->inRandomOrder(mt_rand())->first();
            $uangMuka = Sisa::saldo($sisi)->filter(fn ($s) => $s->sisa > 0)->values();
            [$tahap, $isi] = match (mt_rand(1, 6)) {
                1, 2 => ['faktur', ['price_includes_tax' => mt_rand(0, 1), 'discount' => mt_rand(0, 9).'%', 'lines' => array_map(fn () => ['item_id' => $this->barang->id, 'qty' => (string) (mt_rand(1, 90) / 10), 'price' => (string) mt_rand(1, 99_999), 'tax_id' => $tarif[mt_rand(0, 2)]], range(1, mt_rand(1, 4)))]],
                3 => ['bayar', ['amount' => mt_rand(1, 90_000), 'deposit_tax_id' => $tarif[mt_rand(0, 2)]]],
                4 => $faktur ? ['retur', ['invoice_id' => $faktur->id, 'lines' => $faktur->lines->map(fn ($l) => ['invoice_line_id' => $l->id, 'qty' => mt_rand(0, 1) ? $l->qty : bcdiv($l->qty, '3', 2)])->all()]] : [null, null],
                5 => $faktur && $uangMuka->isNotEmpty() && ($s = $uangMuka[mt_rand(0, $uangMuka->count() - 1)]) ? ['saldo', ['invoice_id' => $faktur->id, 'lines' => [[$s->jenis.'_id' => $s->id, 'amount' => max(1, min($s->sisa, Sisa::satuFaktur($faktur)))]]]] : [null, null],
                default => $uangMuka->isNotEmpty() && mt_rand(0, 1) ? ['kembali', ['lines' => [[$uangMuka[0]->jenis.'_id' => $uangMuka[0]->id, 'amount' => mt_rand(1, $uangMuka[0]->sisa)]]]] : ['batal', null],
            };
            try {
                if ($tahap === 'batal' && $dokumen) {
                    $proses->batalkan($dokumen[array_rand($dokumen)], 'acak', $this->finance);
                    $jumlah['batal']++;
                } elseif ($isi) {
                    $d = $formulir->simpan(Jenis::dari($sisi, $tahap), Request::create('/', 'POST', $isi + $umum), $this->finance);
                    $proses->berlakukan($d, $this->finance);
                    $dokumen[] = $d;
                    $jumlah['berlaku']++;
                }
            } catch (ValidationException) {
            }
        }
        $this->assertGreaterThan(60, $jumlah['berlaku'], json_encode($jumlah));
        $this->assertGreaterThan(3, $jumlah['batal']);
        $this->assertSame([], (new Pemeriksaan)->jalankan());
        $rekap = (new LaporanDagang)->ppn(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2027-12-31'))['total'];
        $this->assertSame([$this->saldo('vat_out'), $this->saldo('vat_in')], [$rekap['sales'], $rekap['purchase']]);
        $this->assertNotSame(0, $rekap['sales']);
        $this->assertSame('1', Setting::find('ppn_aktif')->value);
    }
}
