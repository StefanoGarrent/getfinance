<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Jenis;
use App\Models\PriceLevel;
use App\Models\Tax;
use App\Models\Warehouse;
use App\Models\Withholding;
use App\Services\Laporan;
use App\Services\LaporanDagang;
use App\Services\Sisa;
use App\Support\Sisi;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Tests\TestCase;

class PelengkapTest extends TestCase
{
    private Contact $pelanggan;

    private Contact $pemasok;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pelanggan = Contact::create(['code' => 'C', 'name' => 'Pelanggan', 'is_customer' => true, 'is_active' => true]);
        $this->pemasok = Contact::create(['code' => 'S', 'name' => 'Pemasok', 'is_supplier' => true, 'is_active' => true]);
    }

    private function jasa(Sisi $sisi, int $nilai, ?int $pajak = null, string $tanggal = '2026-01-10'): Model
    {
        return $this->catat($sisi->jual() ? 'faktur-jual' : 'faktur-beli', ['contact_id' => ($sisi->jual() ? $this->pelanggan : $this->pemasok)->id, 'date' => $tanggal,
            'lines' => [['account_id' => $this->akun($sisi->jual() ? '4101' : '6107'), 'description' => 'Jasa', 'qty' => '1', 'price' => (string) $nilai, 'tax_id' => $pajak]]]);
    }

    private function saldo(string $kode): int
    {
        return (new Laporan)->saldoAkun(Account::where('code', $kode)->sole());
    }

    private function pph(): Withholding
    {
        $this->actingAs($this->finance)->post('/pph', ['name' => 'PPh 23 jasa 2%', 'rate' => '2', 'prepaid_account_id' => $this->akun('1403'), 'payable_account_id' => $this->akun('2105')])->assertSessionHasNoErrors();

        return Withholding::sole();
    }

    public function test_withholding_settles_the_invoice_together_with_the_cash(): void
    {
        $this->actingAs($this->finance)->put('/pajak', ['ppn_aktif' => 1]);
        $f = $this->jasa(Sisi::Jual, 1_000_000, Tax::orderBy('id')->value('id'));
        $this->get("/dokumen/terima-pembayaran/baru?faktur={$f->id}")->assertOk()->assertDontSee('PPh dipotong'); // belum ada jenis PPh
        $pph = $this->pph();
        $r = $this->get("/dokumen/terima-pembayaran/baru?faktur={$f->id}")->assertOk()->assertSee('PPh dipotong');
        $this->assertSame([1_000_000, 0], [$r->viewData('invoices')[0]->dasar, $r->viewData('invoices')[0]->dipotong]); // dasar tanpa PPN

        $data = ['contact_id' => $this->pelanggan->id, 'date' => '2026-01-20', 'cash_account_id' => $this->akun('1102'), 'amount' => 1_090_000, 'withholding_id' => $pph->id];
        $this->post('/dokumen/terima-pembayaran', $data + ['post' => 1, 'lines' => [['invoice_id' => $f->id, 'amount' => 1_090_000, 'withheld' => 20_001]]])->assertSessionHasErrors('lines');
        $b = $this->catat('terima-pembayaran', $data + ['lines' => [['invoice_id' => $f->id, 'amount' => 1_090_000, 'withheld' => 20_000]]]);
        $this->assertSame([20_000, 0, 0], [$b->withheld, $b->deposit, Sisa::satuFaktur($f)]);
        $this->assertSame([1_090_000, 20_000, 0], [$this->saldo('1102'), $this->saldo('1403'), $this->saldo('1201')]);
        $this->put("/dokumen/terima-pembayaran/{$b->id}/keterangan", ['memo' => 'Lunas', 'withholding_ref' => 'BP-77'])->assertSessionHasNoErrors();
        foreach (['', '/cetak'] as $u) {
            $this->get("/dokumen/terima-pembayaran/{$b->id}$u")->assertOk()->assertSee('BP-77')->assertSee('20.000');
        }

        // Kita memotong pemasok, tanpa uang keluar untuk bagian pajaknya.
        $g = $this->jasa(Sisi::Beli, 500_000);
        $this->catat('pembayaran', ['contact_id' => $this->pemasok->id, 'date' => '2026-01-21', 'cash_account_id' => $this->akun('1102'), 'amount' => 490_000, 'withholding_id' => $pph->id, 'lines' => [['invoice_id' => $g->id, 'amount' => 490_000, 'withheld' => 10_000]]]);
        $this->assertSame([10_000, 0, 600_000], [$this->saldo('2105'), $this->saldo('2101'), $this->saldo('1102')]);

        $rekap = fn (string $a, string $z) => (new LaporanDagang)->pph(CarbonImmutable::parse($a), CarbonImmutable::parse($z));
        $this->assertSame(['sales' => 20_000, 'purchase' => 10_000], $rekap('2026-01-01', '2026-01-31')['total']);
        $this->assertSame([1_000_000, 20_000], array_slice($rekap('2026-01-01', '2026-01-31')['baris'][1]['sel'], -2));
        $this->get('/laporan/rekap-pph?from=2026-01-01')->assertOk()->assertSee('BP-77');
        $this->post('/periode', ['month' => '2026-01']);
        $this->post("/dokumen/terima-pembayaran/{$b->id}/batalkan", ['reason' => 'Salah'])->assertSessionHasNoErrors();
        $this->assertSame([20_000, -20_000], [$rekap('2026-01-01', '2026-01-31')['total']['sales'], $rekap('2026-12-01', '2026-12-31')['total']['sales']]);
        $this->assertSame(1_110_000, Sisa::satuFaktur($f));

        // Tarif yang sudah dipakai terkunci.
        $isi = ['name' => 'PPh 23', 'prepaid_account_id' => $this->akun('1403'), 'payable_account_id' => $this->akun('2105'), 'is_active' => 1];
        $this->put("/pph/{$pph->id}", $isi + ['rate' => '4'])->assertSessionHasErrors('rate');
        $this->put("/pph/{$pph->id}", $isi + ['rate' => '2.000'])->assertSessionHasNoErrors();
        $this->put("/pph/{$pph->id}", ['payable_account_id' => $this->akun('2101'), 'rate' => '2'] + $isi)->assertSessionHasErrors('payable_account_id');
        $this->delete("/pph/{$pph->id}")->assertSessionHas('error');
        foreach (['/pajak', '/pph/baru', "/pph/{$pph->id}/edit"] as $u) {
            $this->get($u)->assertOk();
        }
        $this->actingAs($this->viewer)->get('/pph/baru')->assertForbidden();
    }

    public function test_withheld_without_a_type_is_ignored(): void
    {
        $f = $this->jasa(Sisi::Jual, 1_000);
        $b = $this->catat('terima-pembayaran', ['contact_id' => $this->pelanggan->id, 'date' => '2026-01-20', 'cash_account_id' => $this->akun('1102'), 'amount' => 900, 'lines' => [['invoice_id' => $f->id, 'amount' => 900, 'withheld' => 100]]]);
        $this->assertSame([0, 100], [$b->withheld, Sisa::satuFaktur($f)]);
    }

    public function test_price_level_fills_the_customers_price(): void
    {
        $barang = fn (string $kode, string $harga) => Item::create(['code' => $kode, 'name' => $kode, 'unit' => 'pcs', 'sell_price' => $harga, 'category_id' => ItemCategory::value('id'), 'is_active' => true]);
        [$a, $b] = [$barang('A', '1000'), $barang('B', '500')];
        $this->actingAs($this->finance)->post('/tingkat-harga', ['name' => 'Grosir', 'prices' => json_encode([$a->id => '850.5', $b->id => '0'])])->assertSessionHasNoErrors();
        $t = PriceLevel::sole();
        $this->assertSame([$a->id => '850.5000'], $t->harga()->all());
        foreach (['bukan json', json_encode([$a->id => '-5']), json_encode([999 => '5'])] as $salah) {
            $this->post('/tingkat-harga', ['name' => 'X', 'prices' => $salah])->assertSessionHasErrors('prices');
        }
        $kontak = ['code' => 'C', 'name' => 'Pelanggan', 'terms' => 0, 'is_active' => 1];
        $this->put("/pelanggan/{$this->pelanggan->id}", $kontak + ['price_level_id' => $t->id])->assertSessionHasNoErrors();
        $this->get("/pelanggan/{$this->pelanggan->id}")->assertSee('Grosir');
        $this->delete("/tingkat-harga/{$t->id}")->assertSessionHas('error');

        $levels = $this->get('/dokumen/faktur-jual/baru')->assertOk()->viewData('levels');
        $this->assertSame([[$this->pelanggan->id => $t->id], '850.5'], [$levels['contacts']->all(), $levels['prices'][$t->id][$a->id]]);
        $this->assertNull($this->get('/dokumen/faktur-beli/baru')->viewData('levels'));

        // Faktur dari pengiriman tanpa pesanan memakai harga yang sama.
        $this->catat('stok-awal', ['warehouse_id' => Warehouse::value('id'), 'lines' => [['item_id' => $a->id, 'qty' => '10', 'unit_cost' => '100'], ['item_id' => $b->id, 'qty' => '10', 'unit_cost' => '100']]]);
        $kirim = $this->catat('pengiriman', ['contact_id' => $this->pelanggan->id, 'date' => '2026-01-05', 'warehouse_id' => Warehouse::value('id'), 'lines' => [['item_id' => $a->id, 'qty' => '1'], ['item_id' => $b->id, 'qty' => '1']]]);
        $this->assertSame(['850.5000', '500.0000'], array_column($this->get("/dokumen/faktur-jual/baru?pengiriman={$kirim->id}")->viewData('rows'), 'price'));

        foreach (['/tingkat-harga', '/tingkat-harga/baru', "/tingkat-harga/{$t->id}/edit", "/pelanggan/{$this->pelanggan->id}/edit"] as $u) {
            $this->get($u)->assertOk();
        }
        $this->put("/pelanggan/{$this->pelanggan->id}", $kontak + ['price_level_id' => ''])->assertSessionHasNoErrors();
        $this->delete("/tingkat-harga/{$t->id}")->assertSessionHas('success');
        $this->actingAs($this->viewer)->get('/tingkat-harga')->assertForbidden();
    }

    public function test_reports_compare_periods(): void
    {
        $this->catat('saldo-awal', $this->dataJurnal('2025-12-31', ['1102' => [10_000, 0]]));
        foreach (['2026-01-15' => 1_000, '2026-02-10' => 3_000, '2026-02-28' => 500, '2026-03-05' => 700] as $t => $n) {
            $this->catat('kas', $this->dataKas('in', $t, ['4101' => $n]));
        }
        $this->catat('kas', $this->dataKas('out', '2026-02-11', ['6102' => 400]));
        $t = fn (string $s) => CarbonImmutable::parse($s);
        $l = new Laporan;
        $akhir = fn (array $r) => array_slice(end($r['baris'])['sel'], 1);

        $r = $l->labaRugi($t('2026-02-01'), $t('2026-02-28'), 'sebelumnya');
        $this->assertSame(['Akun', '#Feb 2026', '#Jan 2026', '#Selisih'], $r['kolom']);
        $this->assertSame([3_100, 1_000, 2_100], $akhir($r));
        $this->assertSame([700, 0, 700], $akhir($l->labaRugi($t('2026-03-01'), $t('2026-03-05'), 'tahun')));
        $this->assertSame([700, 0, 700], $akhir($l->labaRugi($t('2026-03-01'), $t('2026-03-05'), 'sebelumnya'))); // 1-5 Februari
        $this->assertSame([700, 500, 200], $akhir($l->labaRugi($t('2026-03-03'), $t('2026-03-06'), 'sebelumnya'))); // 27 Februari - 2 Maret
        $r = $l->labaRugi($t('2026-01-10'), $t('2026-03-31'), 'bulanan');
        $this->assertSame(['Akun', '#Jan 2026', '#Feb 2026', '#Mar 2026', '#Total'], $r['kolom']);
        $this->assertSame([1_000, 3_100, 700, 4_800], $akhir($r));
        $this->assertSame(4_800, $r['total']['laba']);

        $n = $l->neraca($t('2026-02-28'), 'sebelumnya');
        $this->assertTrue($n['seimbang']);
        $this->assertSame([14_100, 11_000, 3_100], $akhir($n));
        $this->assertSame([14_800, 0, 14_800], $akhir($l->neraca($t('2026-03-31'), 'tahun')));
        foreach (['neraca?banding=tahun', 'neraca/cetak?banding=sebelumnya', 'laba-rugi?banding=bulanan&from=2026-01-01', 'laba-rugi/csv?banding=tahun&format=xlsx', 'laba-rugi?banding=aneh'] as $u) {
            $this->get("/laporan/$u")->assertOk();
        }
    }

    public function test_new_documents_follow_the_shared_roles(): void
    {
        foreach ([Jenis::Aset, Jenis::Penyusutan, Jenis::Pelepasan] as $j) {
            $this->actingAs($this->viewer)->get('/dokumen/'.$j->slug())->assertOk();
            $this->get('/dokumen/'.$j->slug().'/baru')->assertForbidden();
        }
    }
}
