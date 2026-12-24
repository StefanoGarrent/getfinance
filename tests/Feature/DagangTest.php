<?php

namespace Tests\Feature;

use App\Http\Controllers\LaporanController;
use App\Models\Account;
use App\Models\Contact;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Jenis;
use App\Models\Journal;
use App\Models\Setting;
use App\Models\StockMove;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\FormulirDagang;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DagangTest extends TestCase
{
    private Warehouse $gudang;

    private Item $lampu;

    private Item $jasa;

    private Contact $toko;

    private Contact $pabrik;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gudang = Warehouse::sole();
        $kategori = ItemCategory::value('id');
        $this->lampu = Item::create(['code' => 'LMP', 'name' => 'Lampu', 'unit' => 'pcs', 'category_id' => $kategori, 'sell_price' => 150, 'is_active' => true]);
        $this->lampu->units()->create(['name' => 'dus', 'factor' => 12]);
        $this->jasa = Item::create(['code' => 'PSG', 'name' => 'Pemasangan', 'kind' => 'service', 'unit' => 'kali', 'category_id' => $kategori, 'is_active' => true]);
        $this->toko = Contact::create(['code' => 'C1', 'name' => 'Toko Terang', 'is_customer' => true, 'terms' => 30, 'is_active' => true]);
        $this->pabrik = Contact::create(['code' => 'S1', 'name' => 'Pabrik Lampu', 'is_supplier' => true, 'terms' => 14, 'is_active' => true]);
    }

    private function l(Item $item, string $qty, ?string $harga = null, array $lain = []): array
    {
        return ['item_id' => $item->id, 'qty' => $qty, 'price' => $harga] + $lain;
    }

    /** Barang masuk lewat faktur beli langsung. */
    private function beli(string $qty, string $harga, string $tanggal = '2026-01-02'): Model
    {
        return $this->catat('faktur-beli', ['contact_id' => $this->pabrik->id, 'date' => $tanggal, 'warehouse_id' => $this->gudang->id, 'lines' => [$this->l($this->lampu, $qty, $harga)]]);
    }

    private function jual(string $qty, string $harga, string $tanggal = '2026-01-10', array $lain = []): Model
    {
        return $this->catat('faktur-jual', ['contact_id' => $this->toko->id, 'date' => $tanggal, 'warehouse_id' => $this->gudang->id, 'lines' => [$this->l($this->lampu, $qty, $harga)]] + $lain);
    }

    private function bayar(Model $faktur, int $uang, ?int $alokasi = null, string $tanggal = '2026-02-01', array $lain = []): Model
    {
        $jual = $faktur::sisi()->jual();

        return $this->catat($jual ? 'terima-pembayaran' : 'pembayaran', $lain + ['contact_id' => $faktur->contact_id, 'date' => $tanggal, 'cash_account_id' => $this->akun('1102'), 'amount' => $uang,
            'lines' => [['invoice_id' => $faktur->id, 'amount' => $alokasi ?? $uang]]]);
    }

    private function batalkan(Model $d): TestResponse
    {
        return $this->actingAs($this->finance)->post('/dokumen/'.$d::jenis()->slug()."/{$d->id}/batalkan", ['reason' => 'Salah catat']);
    }

    private function saldo(string $kunci): int
    {
        return (new Laporan)->saldoAkun(Account::system($kunci));
    }

    /** @param  array<string, int>  $harus  kunci akun => saldo */
    private function assertSaldo(array $harus): void
    {
        $this->assertSame($harus, collect($harus)->map(fn ($n, $k) => $this->saldo($k))->all());
    }

    /** Isi baris seperti yang ditawarkan formulir dari dokumen asal. */
    private function tawaran(string $url): array
    {
        $isi = $this->get($url)->assertOk()->viewData('rows');

        return array_map(fn ($r) => array_intersect_key($r, array_flip(['order_line_id', 'shipment_line_id', 'invoice_line_id', 'item_id', 'unit', 'qty', 'price', 'discount', 'description'])), $isi);
    }

    public function test_discount_text_and_allocation(): void
    {
        $this->assertSame(['10%', '2.5%', '5000', null, null, null], array_map(Nilai::bacaDiskon(...), ['10 %', '2,5%', '5.000', '120%', 'abc', '-5']));
        [$baris, $total] = Nilai::hitung([['qty' => '3', 'price' => '333.3333', 'discount' => null], ['qty' => '1', 'price' => '1000', 'discount' => '10%'], ['qty' => '1', 'price' => '101', 'discount' => '1']], '100');
        $this->assertSame([1000, 900, 100], array_column($baris, 'amount'));
        $this->assertSame(['subtotal' => 2000, 'discount_amount' => 100, 'tax_total' => 0, 'total' => 1900], $total);
        $this->assertSame(1900, array_sum(array_column($baris, 'net')));
        $this->assertSame(0, Nilai::hitung([['qty' => '1', 'price' => '50', 'discount' => '900']], '10%')[1]['total']);
    }

    public function test_full_sales_cycle_from_quote_to_payment(): void
    {
        $this->beli('100', '100');
        $sales = User::factory()->role('sales')->create();
        $gudang = User::factory()->role('warehouse')->create();

        // Penjualan membuat penawaran dan pesanan.
        $this->actingAs($sales)->post('/dokumen/penawaran', ['contact_id' => $this->toko->id, 'date' => '2026-01-05', 'discount' => '10%', 'lines' => [$this->l($this->lampu, '10', '150'), $this->l($this->jasa, '1', '500')], 'post' => 1])->assertSessionHasNoErrors();
        $pn = Jenis::Penawaran->model()::sole();
        $this->assertSame(['PN/2026/01/0001', 1_800], [$pn->number, $pn->total]);
        $baris = $this->tawaran("/dokumen/pesanan-jual/baru?penawaran={$pn->id}");
        $this->post('/dokumen/pesanan-jual', ['quote_id' => $pn->id, 'contact_id' => $this->toko->id, 'date' => '2026-01-06', 'discount' => '10%', 'lines' => $baris, 'post' => 1])->assertSessionHasNoErrors();
        $pj = Jenis::PesananJual->model()::sole();
        $this->assertSame('Terbuka', $pj->keadaan());
        $this->assertSame(1, Journal::count()); // hanya pembelian

        // Gudang mengirim 6 dari 10. Jasa tidak ikut dikirim.
        $this->actingAs($gudang);
        $baris = $this->tawaran("/dokumen/pengiriman/baru?pesanan={$pj->id}");
        $this->assertCount(1, $baris);
        $kirim = fn (string $qty, string $tgl) => $this->post('/dokumen/pengiriman', ['order_id' => $pj->id, 'contact_id' => $this->toko->id, 'date' => $tgl, 'warehouse_id' => $this->gudang->id, 'lines' => [['qty' => $qty] + $baris[0]], 'post' => 1]);
        $kirim('6', '2026-01-08')->assertSessionHasNoErrors();
        $this->assertSaldo(['delivered' => 600, 'inventory' => 9_400]);
        $kirim('5', '2026-01-09')->assertSessionHasErrors('lines');
        $this->assertStringContainsString('sisa pesanan 4 pcs', session('errors')->first('lines'));
        $this->assertSame('Sebagian', $pj->fresh()->keadaan());
        $sj = Jenis::Pengiriman->model()::posted()->sole();
        $this->get("/dokumen/pengiriman/{$sj->id}")->assertOk()->assertDontSee('>600<', false);

        // Keuangan memfakturkan yang sudah dikirim dan jasanya: (900 + 500) - 10%.
        $this->actingAs($this->finance);
        $baris = $this->tawaran("/dokumen/faktur-jual/baru?pesanan={$pj->id}");
        $this->assertSame(['6.0000', '1.0000'], array_column($baris, 'qty'));
        $fj = $this->catat('faktur-jual', ['order_id' => $pj->id, 'contact_id' => $this->toko->id, 'date' => '2026-01-10', 'discount' => '10%', 'lines' => $baris]);
        $this->assertSame([1_260, '2026-02-09'], [$fj->total, $fj->due_date->toDateString()]);
        $this->assertSaldo(['delivered' => 0, 'receivable' => 1_260, 'sales' => 1_260, 'cogs' => 600]);

        // Dibayar dua kali; yang kedua lebih, jadi uang muka.
        $this->bayar($fj, 500);
        $this->assertSame(760, Sisa::satuFaktur($fj));
        $tp = $this->bayar($fj, 1_000, 760);
        $this->assertSame([240, 'Lunas'], [$tp->deposit, $fj->keadaan(Sisa::satuFaktur($fj))]);
        $this->assertSaldo(['receivable' => 0, 'customer_deposit' => 240]);

        $this->get("/dokumen/pesanan-jual/{$pj->id}")->assertSee('Kirim barang')->assertDontSee('Buat faktur');

        // Sisa pesanan ditutup, lalu tidak bisa dikirim lagi.
        $this->post("/dokumen/pesanan-jual/{$pj->id}/tutup")->assertSessionHas('success');
        $this->actingAs($gudang);
        $kirim('1', '2026-01-20')->assertSessionHasErrors('lines');

        $this->batalkan($sj)->assertSessionHasErrors('dokumen');
        $this->batalkan($pj)->assertSessionHasErrors('dokumen');
        $this->batalkan($fj)->assertSessionHasErrors('dokumen');
        $this->assertStringContainsString('Penerimaan pembayaran TP/2026/02/0001', session('errors')->first('dokumen'));
    }

    public function test_deliver_three_then_invoice_one_by_one_leaves_no_rupiah(): void
    {
        $this->beli('3', '333.3333'); // 3 barang senilai 1.000
        $sj = $this->catat('pengiriman', ['contact_id' => $this->toko->id, 'date' => '2026-01-05', 'warehouse_id' => $this->gudang->id, 'lines' => [$this->l($this->lampu, '3')]]);
        $hpp = [];
        foreach ([1, 2, 3] as $n) {
            $baris = $this->tawaran("/dokumen/faktur-jual/baru?pengiriman={$sj->id}");
            $this->assertSame('150.0000', $baris[0]['price']); // harga jual barang
            $f = $this->catat('faktur-jual', ['contact_id' => $this->toko->id, 'date' => '2026-01-06', 'lines' => [['qty' => '1'] + $baris[0]]]);
            $hpp[] = $f->lines()->value('cost');
        }
        $this->assertSame([333, 333, 334], $hpp);
        $this->assertSaldo(['delivered' => 0, 'cogs' => 1_000]);

        // Membatalkan yang tengah membuka lagi satu barang, dan faktur berikutnya mengambil tepat sisanya.
        $this->batalkan(Jenis::FakturJual->model()::orderBy('id')->skip(1)->first())->assertSessionHasNoErrors();
        $baris = $this->tawaran("/dokumen/faktur-jual/baru?pengiriman={$sj->id}");
        $f = $this->catat('faktur-jual', ['contact_id' => $this->toko->id, 'date' => '2026-01-07', 'lines' => $baris]);
        $this->assertSame(333, $f->lines()->value('cost'));
        $this->assertSaldo(['delivered' => 0, 'cogs' => 1_000]);
    }

    public function test_nominal_order_discount_is_shared_and_last_invoice_takes_the_rest(): void
    {
        $this->beli('10', '10');
        $pj = $this->catat('pesanan-jual', ['contact_id' => $this->toko->id, 'date' => '2026-01-05', 'discount' => '100', 'lines' => [$this->l($this->lampu, '3', '1000')]]);
        $diskon = [];
        foreach (['2026-01-06', '2026-01-07', '2026-01-08'] as $tgl) {
            $baris = $this->tawaran("/dokumen/pengiriman/baru?pesanan={$pj->id}");
            $sj = $this->catat('pengiriman', ['order_id' => $pj->id, 'contact_id' => $this->toko->id, 'date' => $tgl, 'warehouse_id' => $this->gudang->id, 'lines' => [['qty' => '1'] + $baris[0]]]);
            $r = $this->get("/dokumen/faktur-jual/baru?pengiriman={$sj->id}");
            $diskon[] = (int) $r->viewData('document')->discount;
            $this->catat('faktur-jual', ['order_id' => $pj->id, 'contact_id' => $this->toko->id, 'date' => $tgl, 'discount' => $r->viewData('document')->discount, 'lines' => $this->tawaran("/dokumen/faktur-jual/baru?pengiriman={$sj->id}")]);
        }
        $this->assertSame([33, 33, 34], $diskon);
        $this->assertSaldo(['sales' => 2_900]);
        $this->assertSame('Selesai', $pj->fresh()->keadaan());
    }

    public function test_purchase_price_difference_goes_to_stock_only_for_what_remains(): void
    {
        $pb = $this->catat('pesanan-beli', ['contact_id' => $this->pabrik->id, 'date' => '2026-01-02', 'lines' => [$this->l($this->lampu, '10', '100')]]);
        $tb = $this->catat('penerimaan-barang', ['order_id' => $pb->id, 'contact_id' => $this->pabrik->id, 'date' => '2026-01-03', 'warehouse_id' => $this->gudang->id, 'lines' => $this->tawaran("/dokumen/penerimaan-barang/baru?pesanan={$pb->id}")]);
        $this->assertSaldo(['received' => 1_000, 'inventory' => 1_000]);
        $this->jual('4', '200', '2026-01-04');

        // Harga faktur 120: selisih 200, 6 dari 10 masih di stok.
        $baris = $this->tawaran("/dokumen/faktur-beli/baru?pengiriman={$tb->id}");
        $fb = $this->catat('faktur-beli', ['order_id' => $pb->id, 'contact_id' => $this->pabrik->id, 'date' => '2026-01-05', 'lines' => [['price' => '120'] + $baris[0]]]);
        $this->assertSaldo(['received' => 0, 'payable' => 1_200, 'inventory' => 720, 'purchase_variance' => 80]);
        $this->assertSame(720, $this->lampu->fresh()->value);

        // Setelah stok habis, pembatalan faktur tidak menyentuh persediaan.
        $this->jual('6', '200', '2026-01-06');
        $this->batalkan($fb)->assertSessionHasNoErrors();
        $this->assertSaldo(['received' => 1_000, 'payable' => 0, 'inventory' => 0, 'purchase_variance' => -120]);
    }

    public function test_cheaper_purchase_invoice_lowers_stock_value(): void
    {
        $tb = $this->catat('penerimaan-barang', ['contact_id' => $this->pabrik->id, 'date' => '2026-01-03', 'warehouse_id' => $this->gudang->id, 'lines' => [$this->l($this->lampu, '1', '1200', ['unit' => 'dus'])]]);
        $this->assertSame(['12.0000', 1_200], [$this->lampu->fresh()->qty, $this->lampu->fresh()->value]);
        $baris = $this->tawaran("/dokumen/faktur-beli/baru?pengiriman={$tb->id}");
        $fb = $this->catat('faktur-beli', ['contact_id' => $this->pabrik->id, 'date' => '2026-01-05', 'discount' => '25%', 'lines' => $baris]);
        $this->assertSaldo(['payable' => 900, 'inventory' => 900, 'purchase_variance' => 0]);
        $this->batalkan($fb)->assertSessionHasNoErrors();
        $this->assertSaldo(['payable' => 0, 'inventory' => 1_200, 'received' => 1_200]);
    }

    public function test_invoice_with_expense_and_service_lines(): void
    {
        $this->catat('faktur-beli', ['contact_id' => $this->pabrik->id, 'date' => '2026-01-05', 'reference' => 'INV-9', 'lines' => [
            ['account_id' => $this->akun('6103'), 'description' => 'Listrik', 'qty' => '1', 'price' => '700'], $this->l($this->jasa, '2', '50')]]);
        $this->assertSaldo(['payable' => 800, 'cogs' => 100]);
        $this->assertSame(700, (new Laporan)->saldoAkun(Account::where('code', '6103')->sole()));

        $data = ['contact_id' => $this->pabrik->id, 'date' => '2026-01-05'];
        $this->post('/dokumen/faktur-beli', $data + ['lines' => [['account_id' => $this->akun('1301'), 'description' => 'x', 'qty' => '1', 'price' => '7']]])->assertSessionHasErrors('lines.0.account_id');
        $this->post('/dokumen/faktur-beli', $data + ['lines' => [['account_id' => $this->akun('6103'), 'qty' => '1', 'price' => '7']]])->assertSessionHasErrors('lines.0.description');
        $this->post('/dokumen/faktur-beli', $data + ['lines' => [$this->l($this->lampu, '1', '7')], 'post' => 1])->assertSessionHasErrors('warehouse_id');
        $this->post('/dokumen/faktur-beli', ['contact_id' => $this->toko->id] + $data + ['lines' => [$this->l($this->jasa, '1', '7')]])->assertSessionHasErrors('contact_id');
        $this->post('/dokumen/faktur-beli', $data + ['lines' => [$this->l($this->jasa, '1', '7', ['discount' => 'banyak'])]])->assertSessionHasErrors('lines.0.discount');
        $this->post('/dokumen/faktur-beli', $data + ['lines' => 'x'])->assertSessionHasErrors('lines');
    }

    public function test_return_on_paid_invoice_becomes_credit_that_can_be_used_or_refunded(): void
    {
        $this->beli('10', '100');
        $fj = $this->jual('5', '200');
        $this->bayar($fj, 1_000);
        $baris = $this->tawaran("/dokumen/retur-jual/baru?faktur={$fj->id}");
        $data = ['invoice_id' => $fj->id, 'date' => '2026-02-05', 'warehouse_id' => $this->gudang->id];
        $rj = $this->catat('retur-jual', $data + ['lines' => [['qty' => '2'] + $baris[0]]]);
        $this->assertSame([400, 0, 400], [$rj->total, $rj->applied, $rj->credit]);
        $this->assertSaldo(['receivable' => -400, 'sales_return' => -400, 'cogs' => 300, 'inventory' => 700]);
        $this->post('/dokumen/retur-jual', $data + ['lines' => [['qty' => '4'] + $baris[0]], 'post' => 1])->assertSessionHasErrors('lines');
        $this->post('/dokumen/retur-jual', ['date' => '2026-01-01'] + $data + ['lines' => [['qty' => '1'] + $baris[0]], 'post' => 1])->assertSessionHasErrors('lines'); // sebelum fakturnya

        // 250 dipakai di faktur lain, 150 dikembalikan.
        $lain = $this->jual('2', '125', '2026-02-06');
        $this->get("/dokumen/pakai-saldo-pelanggan/baru?faktur={$lain->id}")->assertOk()->assertSee($rj->number);
        $uj = $this->catat('pakai-saldo-pelanggan', ['invoice_id' => $lain->id, 'date' => '2026-02-07', 'lines' => [['trade_return_id' => $rj->id, 'amount' => 250]]]);
        $this->assertSame([0, 0], [$uj->journals()->count(), Sisa::satuFaktur($lain)]);
        $kembali = ['contact_id' => $this->toko->id, 'date' => '2026-02-08', 'cash_account_id' => $this->akun('1102')];
        $this->post('/dokumen/pengembalian-pelanggan', $kembali + ['lines' => [['trade_return_id' => $rj->id, 'amount' => 151]], 'post' => 1])->assertSessionHasErrors('lines');
        $kj = $this->catat('pengembalian-pelanggan', $kembali + ['lines' => [['trade_return_id' => $rj->id, 'amount' => 150]]]);
        $this->assertSaldo(['receivable' => 0]);

        $this->batalkan($rj)->assertSessionHasErrors('dokumen');
        foreach ([$kj, $uj, $rj] as $d) {
            $this->batalkan($d)->assertSessionHasNoErrors();
        }
        $this->assertSaldo(['receivable' => 250, 'sales_return' => 0]);
    }

    public function test_return_of_unpaid_invoice_reduces_it_and_full_return_takes_exact_amounts(): void
    {
        $this->beli('3', '333.3333');
        $fj = $this->jual('3', '333.5', lain: ['discount' => '1']); // 1.001 - 1
        $this->assertSame(1_000, $fj->total);
        $baris = $this->tawaran("/dokumen/retur-jual/baru?faktur={$fj->id}");
        $nilai = [];
        foreach ([1, 2, 3] as $n) {
            $r = $this->catat('retur-jual', ['invoice_id' => $fj->id, 'date' => '2026-01-11', 'warehouse_id' => $this->gudang->id, 'lines' => [['qty' => '1'] + $baris[0]]]);
            $nilai[] = [$r->total, $r->lines()->value('cost')];
        }
        $this->assertSame([[333, 333], [333, 333], [334, 334]], $nilai);
        $this->assertSaldo(['receivable' => 0, 'inventory' => 1_000, 'cogs' => 0]);
    }

    public function test_return_before_invoicing(): void
    {
        $this->beli('10', '100');
        $pj = $this->catat('pesanan-jual', ['contact_id' => $this->toko->id, 'date' => '2026-01-04', 'lines' => [$this->l($this->lampu, '5', '200')]]);
        $sj = $this->catat('pengiriman', ['order_id' => $pj->id, 'contact_id' => $this->toko->id, 'date' => '2026-01-05', 'warehouse_id' => $this->gudang->id, 'lines' => $this->tawaran("/dokumen/pengiriman/baru?pesanan={$pj->id}")]);
        $baris = $this->tawaran("/dokumen/retur-jual/baru?pengiriman={$sj->id}");
        $this->catat('retur-jual', ['shipment_id' => $sj->id, 'date' => '2026-01-06', 'warehouse_id' => $this->gudang->id, 'lines' => [['qty' => '2'] + $baris[0]]]);
        $this->assertSaldo(['delivered' => 300, 'inventory' => 700, 'receivable' => 0]);
        $this->assertSame('3.0000', $this->tawaran("/dokumen/faktur-jual/baru?pengiriman={$sj->id}")[0]['qty']);
        $this->assertSame('2.0000', $this->tawaran("/dokumen/pengiriman/baru?pesanan={$pj->id}")[0]['qty']); // bisa dikirim ulang
    }

    public function test_purchase_returns_use_current_cost(): void
    {
        $fb = $this->beli('10', '100');
        $this->beli('10', '300', '2026-01-03'); // rata-rata 200
        $baris = $this->tawaran("/dokumen/retur-beli/baru?faktur={$fb->id}");
        $rb = $this->catat('retur-beli', ['invoice_id' => $fb->id, 'date' => '2026-01-04', 'warehouse_id' => $this->gudang->id, 'lines' => [['qty' => '4'] + $baris[0]]]);
        $this->assertSame([400, 400, 0], [$rb->total, $rb->applied, $rb->credit]);
        $this->assertSaldo(['payable' => 3_600, 'inventory' => 3_200, 'purchase_variance' => 400]);

        $tb = $this->catat('penerimaan-barang', ['contact_id' => $this->pabrik->id, 'date' => '2026-01-05', 'warehouse_id' => $this->gudang->id, 'lines' => [$this->l($this->lampu, '4', '200')]]);
        $baris = $this->tawaran("/dokumen/retur-beli/baru?pengiriman={$tb->id}");
        $this->catat('retur-beli', ['shipment_id' => $tb->id, 'date' => '2026-01-06', 'warehouse_id' => $this->gudang->id, 'lines' => [['qty' => '1'] + $baris[0]]]);
        $this->assertSaldo(['received' => 600, 'inventory' => 3_800]);
        $this->batalkan($rb)->assertSessionHasNoErrors();
        $this->assertSaldo(['payable' => 4_000, 'purchase_variance' => 0]);
    }

    public function test_payment_rules_discount_and_deposit(): void
    {
        $this->beli('10', '100');
        $a = $this->jual('2', '500');
        $b = $this->jual('1', '300', '2026-01-12');
        $data = ['contact_id' => $this->toko->id, 'date' => '2026-02-01', 'cash_account_id' => $this->akun('1102')];
        $coba = fn (array $isi) => $this->actingAs($this->finance)->post('/dokumen/terima-pembayaran', $isi + $data + ['post' => 1]);
        $coba(['amount' => 1_500, 'lines' => [['invoice_id' => $a->id, 'amount' => 1_001]]])->assertSessionHasErrors('lines');
        $coba(['amount' => 500, 'lines' => [['invoice_id' => $a->id, 'amount' => 600]]])->assertSessionHasErrors('amount');
        $coba(['amount' => 990, 'lines' => [['invoice_id' => $a->id, 'amount' => 990, 'discount' => 10]]])->assertSessionHasErrors('discount_account_id');
        $coba(['amount' => 100, 'date' => '2026-01-11', 'lines' => [['invoice_id' => $b->id, 'amount' => 100]]])->assertSessionHasErrors('lines'); // sebelum fakturnya
        $coba(['amount' => 0, 'lines' => []])->assertSessionHasErrors('amount');

        $tp = $this->catat('terima-pembayaran', $data + ['amount' => 1_290, 'discount_account_id' => $this->akun('8199'), 'lines' => [['invoice_id' => $a->id, 'amount' => 990, 'discount' => 10], ['invoice_id' => $b->id, 'amount' => 200]]]);
        $this->assertSame([100, 0, 100], [$tp->deposit, Sisa::satuFaktur($a), Sisa::satuFaktur($b)]);
        $this->assertSaldo(['receivable' => 100, 'customer_deposit' => 100]);

        $uj = $this->catat('pakai-saldo-pelanggan', ['invoice_id' => $b->id, 'date' => '2026-02-02', 'lines' => [['payment_id' => $tp->id, 'amount' => 100]]]);
        $this->assertSaldo(['receivable' => 0, 'customer_deposit' => 0]);
        $this->batalkan($tp)->assertSessionHasErrors('dokumen');
        $this->batalkan($uj)->assertSessionHasNoErrors();
        $this->batalkan($tp)->assertSessionHasNoErrors();
        $this->assertSaldo(['receivable' => 1_300, 'customer_deposit' => 0]);

        // Uang muka tanpa faktur, lalu dikembalikan. Di sisi beli bercermin.
        $dp = $this->catat('pembayaran', ['contact_id' => $this->pabrik->id, 'date' => '2026-02-01', 'cash_account_id' => $this->akun('1102'), 'amount' => 700]);
        $this->assertSaldo(['supplier_deposit' => 700]);
        $this->catat('pengembalian-pemasok', ['contact_id' => $this->pabrik->id, 'date' => '2026-02-03', 'cash_account_id' => $this->akun('1102'), 'lines' => [['payment_id' => $dp->id, 'amount' => 300]]]);
        $this->assertSaldo(['supplier_deposit' => 400]);
    }

    public function test_opening_receivables_payables_and_deposits(): void
    {
        $fj = $this->catat('faktur-jual', ['is_opening' => 1, 'contact_id' => $this->toko->id, 'reference' => 'LAMA-1', 'due_date' => '2025-11-30', 'amount' => 5_000]);
        $this->catat('faktur-beli', ['is_opening' => 1, 'contact_id' => $this->pabrik->id, 'reference' => 'LAMA-2', 'due_date' => '2026-01-15', 'amount' => 3_000]);
        $dp = $this->catat('terima-pembayaran', ['is_opening' => 1, 'contact_id' => $this->toko->id, 'amount' => 400]);
        $this->assertSame('2025-12-31', $fj->date->toDateString());
        $this->assertSaldo(['receivable' => 5_000, 'payable' => 3_000, 'customer_deposit' => 400, 'opening_equity' => 1_600]);
        $this->bayar($fj, 5_000);
        $this->get("/dokumen/faktur-jual/{$fj->id}")->assertOk();
        $this->get("/dokumen/terima-pembayaran/{$dp->id}")->assertOk();
        foreach (['faktur-jual', 'faktur-beli', 'terima-pembayaran', 'pembayaran'] as $s) {
            $this->get("/dokumen/$s/baru?awal=1")->assertOk();
        }
        // Saldo awal bukan penjualan.
        $this->assertSame([0, 0, 0, 0, 0], (new LaporanDagang)->perKontak(Sisi::Jual, CarbonImmutable::parse('2025-01-01'), CarbonImmutable::parse('2026-12-31'), true)['total']);
    }

    public function test_old_reports_do_not_change_after_voiding_in_closed_period(): void
    {
        $this->beli('10', '100');
        $fj = $this->jual('2', '500');
        foreach (['2026-01', '2026-02'] as $bulan) {
            $this->post('/periode', ['month' => $bulan])->assertSessionHas('success');
        }
        $this->batalkan($fj)->assertSessionHasNoErrors();
        $l = new LaporanDagang;
        $jan = CarbonImmutable::parse('2026-01-31');
        $this->assertSame([1_000, 0], [$l->umur(Sisi::Jual, $jan)['total'], $l->umur(Sisi::Jual, CarbonImmutable::today())['total']]);
        $this->assertSame(1_000, $l->perBarang(Sisi::Jual, $jan->startOfMonth(), $jan, true)['total'][2]);
        $this->assertSame(0, $l->perBarang(Sisi::Jual, $jan->startOfMonth(), CarbonImmutable::today(), true)['total'][2]);
    }

    public function test_copying_active_document_drops_its_source_but_void_copy_keeps_it(): void
    {
        $this->beli('10', '100');
        $sj = $this->catat('pengiriman', ['contact_id' => $this->toko->id, 'date' => '2026-01-05', 'warehouse_id' => $this->gudang->id, 'lines' => [$this->l($this->lampu, '3')]]);
        $fj = $this->catat('faktur-jual', ['contact_id' => $this->toko->id, 'date' => '2026-01-06', 'lines' => $this->tawaran("/dokumen/faktur-jual/baru?pengiriman={$sj->id}")]);
        $kelas = Jenis::FakturJual->model();
        $this->post("/dokumen/faktur-jual/{$fj->id}/salin")->assertRedirect();
        $this->assertNull($kelas::latest('id')->first()->lines()->value('shipment_line_id'));
        $this->batalkan($fj)->assertSessionHasNoErrors();
        $this->post("/dokumen/faktur-jual/{$fj->id}/salin");
        $baru = $kelas::latest('id')->first();
        $this->get("/dokumen/faktur-jual/{$baru->id}/edit")->assertOk();
        $this->post("/dokumen/faktur-jual/{$baru->id}/berlakukan")->assertSessionHasNoErrors();
        $this->assertSaldo(['delivered' => 0, 'cogs' => 300]);
    }

    public function test_roles_only_reach_their_side(): void
    {
        $this->beli('10', '7777');
        $fj = $this->jual('1', '9000');
        $peran = fn (string $r) => User::factory()->role($r)->create();
        $status = fn (string $u) => $this->get($u)->getStatusCode();
        $url = ['/dokumen/penawaran/baru', '/dokumen/pesanan-jual', "/dokumen/faktur-jual/{$fj->id}", '/dokumen/faktur-jual/baru', '/pelanggan/baru', '/dokumen/pesanan-beli/baru', '/dokumen/faktur-beli', '/pemasok', '/dokumen/pengiriman', '/dokumen/pengiriman/baru', '/laporan/umur-piutang', '/laporan/umur-utang', '/perusahaan'];
        foreach ([
            'sales' => [200, 200, 200, 403, 200, 403, 403, 403, 200, 403, 200, 403, 403],
            'purchasing' => [403, 403, 403, 403, 403, 200, 200, 200, 200, 403, 403, 200, 403],
            'warehouse' => [403, 403, 403, 403, 403, 403, 403, 403, 200, 200, 403, 403, 403],
            'viewer' => [403, 200, 200, 403, 403, 403, 200, 200, 200, 403, 200, 200, 403],
        ] as $r => $harus) {
            $this->actingAs($peran($r));
            $this->assertSame($harus, array_map($status, $url), $r);
            $this->get('/')->assertOk();
        }

        // Penjualan tidak melihat HPP dan laba.
        $this->actingAs($peran('sales'));
        foreach (["/dokumen/faktur-jual/{$fj->id}", '/laporan/penjualan-barang?from=2026-01-01', '/laporan/penjualan-pelanggan/csv?from=2026-01-01', '/dokumen/faktur-jual/csv'] as $u) {
            $r = $this->get($u)->assertOk();
            $isi = str_contains($u, 'csv') ? $r->streamedContent() : $r->getContent();
            $this->assertStringNotContainsString('7.777', $isi);
            $this->assertStringNotContainsString('7777', $isi);
            $this->assertStringNotContainsString('HPP', $isi);
        }

        // Gudang menerima barang dari pesanan tanpa melihat harganya, dan tidak bisa tanpa pesanan.
        $pb = $this->catat('pesanan-beli', ['contact_id' => $this->pabrik->id, 'date' => '2026-01-20', 'lines' => [$this->l($this->lampu, '2', '8888')]]);
        $this->actingAs($peran('warehouse'));
        $this->get('/dokumen/penerimaan-barang/baru')->assertOk()->assertSee($pb->number)->assertDontSee('8888');
        $r = $this->get("/dokumen/penerimaan-barang/baru?pesanan={$pb->id}")->assertOk()->assertDontSee('8888')->assertDontSee('8.888');
        $data = ['contact_id' => $this->pabrik->id, 'date' => '2026-01-21', 'warehouse_id' => $this->gudang->id, 'post' => 1];
        $this->post('/dokumen/penerimaan-barang', $data + ['lines' => [$this->l($this->lampu, '1', '1')]])->assertSessionHasErrors('lines');
        $this->post('/dokumen/penerimaan-barang', $data + ['order_id' => $pb->id, 'lines' => [['qty' => '2'] + $r->viewData('rows')[0]]])->assertSessionHasNoErrors();
        $tb = Jenis::Penerimaan->model()::sole();
        $this->get("/dokumen/penerimaan-barang/{$tb->id}")->assertOk()->assertDontSee('17.776')->assertDontSee('8.888');
    }

    public function test_foreign_source_lines_are_rejected(): void
    {
        $this->beli('10', '100');
        $lain = Contact::create(['code' => 'C2', 'name' => 'Lain', 'is_customer' => true, 'is_active' => true]);
        $sj = $this->catat('pengiriman', ['contact_id' => $this->toko->id, 'date' => '2026-01-05', 'warehouse_id' => $this->gudang->id, 'lines' => [$this->l($this->lampu, '3')]]);
        $pj = $this->catat('pesanan-jual', ['contact_id' => $this->toko->id, 'date' => '2026-01-05', 'lines' => [$this->l($this->lampu, '3', '1')]]);
        $fj = $this->jual('1', '100');
        $kiriman = ['shipment_line_id' => $sj->lines()->value('id'), 'qty' => '1', 'price' => '5'];
        $this->post('/dokumen/faktur-jual', ['contact_id' => $lain->id, 'date' => '2026-01-06', 'lines' => [$kiriman]])->assertSessionHasErrors('lines.0.qty');
        $this->post('/dokumen/faktur-jual', ['contact_id' => $this->toko->id, 'date' => '2026-01-06', 'lines' => [['order_line_id' => $pj->lines()->value('id'), 'qty' => '1', 'price' => '5']]])->assertSessionHasErrors('lines.0.qty');
        $this->post('/dokumen/pengiriman', ['order_id' => $pj->id, 'contact_id' => $lain->id, 'warehouse_id' => $this->gudang->id, 'date' => '2026-01-06', 'lines' => [$this->l($this->lampu, '1')]])->assertSessionHasErrors('contact_id');
        $this->post('/dokumen/terima-pembayaran', ['contact_id' => $lain->id, 'date' => '2026-02-06', 'cash_account_id' => $this->akun('1102'), 'amount' => 5, 'lines' => [['invoice_id' => $fj->id, 'amount' => 5]]])->assertSessionHasErrors('lines');
        $this->get("/dokumen/faktur-beli/{$fj->id}")->assertNotFound();
        $this->get("/dokumen/retur-beli/baru?faktur={$fj->id}")->assertNotFound();
        $this->get('/dokumen/faktur-jual/baru?pesanan[]=1&pengiriman=abc')->assertOk();
    }

    public function test_contacts(): void
    {
        $data = ['code' => 'C9', 'name' => 'Baru', 'terms' => 7];
        $sales = User::factory()->role('sales')->create();
        $this->actingAs($sales)->post('/pelanggan', $data + ['both' => 1])->assertSessionHasNoErrors();
        $k = Contact::where('code', 'C9')->sole();
        $this->assertSame([true, false], [$k->is_customer, (bool) $k->is_supplier]); // tidak berhak di sisi beli
        $this->actingAs($this->finance)->put("/pelanggan/{$k->id}", $data + ['both' => 1, 'is_active' => 1]);
        $this->assertTrue($k->fresh()->is_supplier);
        $this->actingAs($sales)->put("/pelanggan/{$k->id}", ['name' => 'Ganti'] + $data + ['is_active' => 1]);
        $this->assertTrue($k->fresh()->is_supplier); // tidak ikut terhapus
        $this->actingAs($this->finance)->post('/pemasok', $data)->assertSessionHasErrors('code');
        $this->beli('1', '10');
        $this->delete("/pemasok/{$this->pabrik->id}")->assertSessionHas('error');
        $this->delete("/pelanggan/{$k->id}")->assertSessionHas('success');
        $this->get("/pelanggan/{$this->pabrik->id}")->assertNotFound();
        foreach (['/pelanggan', '/pelanggan/csv', "/pelanggan/{$this->toko->id}", "/pemasok/{$this->pabrik->id}", "/pemasok/{$this->pabrik->id}/edit", '/pemasok?q[]=x'] as $u) {
            $this->get($u)->assertOk();
        }
    }

    public function test_every_page_and_report_opens(): void
    {
        $this->beli('20', '100');
        $pn = $this->catat('penawaran', ['contact_id' => $this->toko->id, 'date' => '2026-01-04', 'lines' => [$this->l($this->lampu, '2', '150', ['discount' => '5%', 'description' => 'Putih'])]]);
        $sj = $this->catat('pengiriman', ['contact_id' => $this->toko->id, 'date' => '2026-01-05', 'warehouse_id' => $this->gudang->id, 'lines' => [$this->l($this->lampu, '3')]]);
        $fj = $this->jual('5', '200', lain: ['discount' => '100']);
        $rj = $this->catat('retur-jual', ['invoice_id' => $fj->id, 'date' => '2026-01-11', 'warehouse_id' => $this->gudang->id, 'lines' => [['qty' => '1', 'invoice_line_id' => $fj->lines()->value('id')]]]);
        $tp = $this->bayar($fj, 900, 720);
        $lagi = $this->jual('1', '100', '2026-02-02');
        $uj = $this->catat('pakai-saldo-pelanggan', ['invoice_id' => $lagi->id, 'date' => '2026-02-03', 'lines' => [['payment_id' => $tp->id, 'amount' => 100]]]);
        $kj = $this->catat('pengembalian-pelanggan', ['contact_id' => $this->toko->id, 'date' => '2026-02-04', 'cash_account_id' => $this->akun('1102'), 'lines' => [['payment_id' => $tp->id, 'amount' => 50]]]);
        foreach ([$pn, $sj, $fj, $rj, $tp, $uj, $kj, Jenis::FakturBeli->model()::first()] as $d) {
            $slug = $d::jenis()->slug();
            foreach (["/dokumen/$slug", "/dokumen/$slug/csv", "/dokumen/$slug/{$d->id}", "/dokumen/$slug/{$d->id}/cetak"] as $u) {
                $this->get($u)->assertOk();
            }
            $this->post("/dokumen/$slug/{$d->id}/salin")->assertRedirect();
            $this->get("/dokumen/$slug/".$d::max('id').'/edit')->assertOk();
        }
        foreach (Jenis::cases() as $j) {
            $this->get("/dokumen/{$j->slug()}")->assertOk();
            if (! in_array($j->tahap(), ['retur', 'saldo'], true)) {
                $this->get("/dokumen/{$j->slug()}/baru")->assertOk();
            }
        }
        $this->get("/dokumen/terima-pembayaran/baru?kontak={$this->toko->id}")->assertOk();
        foreach (array_keys(LaporanController::DAFTAR) as $n) {
            foreach (['', '/cetak', '/csv'] as $akhir) {
                $this->get("/laporan/$n$akhir?from=2026-01-01&to=2026-12-23")->assertOk();
            }
        }
        $this->get('/cari?q=terang')->assertSee($fj->number);
        $this->get('/dokumen/faktur-jual?bayar=lewat')->assertOk();
        $this->get('/')->assertSee('Utang ke pemasok');

        $l = new LaporanDagang;
        $akhir = CarbonImmutable::today();
        $this->assertSame($this->saldo('receivable'), $l->umur(Sisi::Jual, $akhir)['total']);
        $this->assertSame($this->saldo('receivable'), $l->kartu(Sisi::Jual, $this->toko, $akhir->startOfYear(), $akhir)['total']);
        // 900 + 100 penjualan, 180 retur, HPP 600 - 100.
        $this->assertSame([1_000, 180, 820, 500, 320], $l->perBarang(Sisi::Jual, $akhir->startOfYear(), $akhir, true)['total']);
        $this->assertSame([1_000, 180, 820], $l->perKontak(Sisi::Jual, $akhir->startOfYear(), $akhir, false)['total']);
    }

    public function test_nightly_check_notices_mismatched_receivables(): void
    {
        $this->beli('1', '10');
        $fj = $this->jual('1', '500');
        $this->periksaDiAkhir = false;
        DB::table('invoices')->where('id', $fj->id)->update(['total' => 499]);
        $this->assertStringContainsString('1201 Piutang usaha di buku besar Rp 500, sedangkan rincian dokumennya Rp 499', implode(' ', (new Pemeriksaan)->jalankan()));
    }

    public function test_official_start_clears_trial_transactions_once(): void
    {
        $storage = sys_get_temp_dir().'/gf-'.uniqid();
        File::ensureDirectoryExists($storage.'/app/private');
        $this->app->useStoragePath($storage);
        config(['filesystems.disks.local.root' => $storage.'/app/private']);
        try {
            $this->beli('10', '100');
            $fj = $this->jual('1', '500');
            $this->bayar($fj, 500);
            $this->post("/dokumen/faktur-jual/{$fj->id}/lampiran", ['file' => UploadedFile::fake()->image('a.jpg')])->assertSessionHasNoErrors();
            $aset = $this->catat('aset', ['mode' => 'baru', 'name' => 'Laptop', 'acquired_on' => '2026-01-10', 'cost' => 1_200, 'life_months' => 12, 'asset_account_id' => $this->akun('1503'), 'accumulated_account_id' => $this->akun('1590'), 'expense_account_id' => $this->akun('6108'), 'offset_account_id' => $this->akun('1102')]);
            $this->catat('penyusutan', ['month' => '2026-01']);
            $this->catat('pelepasan-aset', ['asset_id' => $aset->id, 'date' => '2026-02-10', 'proceeds' => 0, 'result_account_id' => $this->akun('8199')]);
            $this->post('/rekonsiliasi', ['account_id' => $this->akun('1102'), 'date' => '2026-12-01', 'ending_balance' => 500])->assertSessionHasNoErrors();
            $this->post('/rekonsiliasi/'.DB::table('bank_reconciliations')->max('id').'/cocokkan', ['buku' => [DB::table('journal_lines')->where('account_id', $this->akun('1102'))->min('id')]])->assertSessionHasNoErrors();
            $this->post('/perusahaan/mulai-resmi', ['confirm' => 'MULAI RESMI'])->assertForbidden();
            $this->actingAs($this->admin)->get('/perusahaan')->assertSee('Mulai pembukuan resmi');
            $this->post('/perusahaan/mulai-resmi', ['confirm' => 'mulai'])->assertSessionHasErrors('confirm');
            $this->assertGreaterThan(0, Journal::count());

            $this->post('/perusahaan/mulai-resmi', ['confirm' => 'MULAI RESMI'])->assertSessionHas('success');
            $this->assertSame([0, 0, 0], [Journal::count(), StockMove::count(), DB::table('invoices')->count()]);
            $this->assertSame([0, 0, 0, 0], array_map(fn ($t) => DB::table($t)->count(), ['assets', 'depreciation_lines', 'bank_reconciliations', 'bank_match_lines']));
            $this->assertSame(['0.0000', 0], [$this->lampu->fresh()->qty, $this->lampu->fresh()->value]);
            $this->assertSame([2, 2], [Contact::count(), Item::count()]);
            $this->assertCount(1, File::glob($storage.'/backups/*'));
            $this->assertSame([], File::allFiles($storage.'/app/private'));

            $this->post('/perusahaan/mulai-resmi', ['confirm' => 'MULAI RESMI'])->assertNotFound();
            $this->put('/perusahaan', ['company_name' => 'PT', 'start_date' => '2026-07-01'])->assertSessionHasNoErrors();
            $this->assertSame('2026-07-01', Setting::startDate()->toDateString());
            $this->assertSame('FB/2026/08/0001', $this->beli('1', '5', '2026-08-01')->number);
        } finally {
            File::deleteDirectory($storage);
        }
    }

    /** Ratusan dokumen jual beli acak di kedua sisi. Semua butir pemeriksaan harus tetap cocok. */
    public function test_random_trade_always_reconciles(): void
    {
        mt_srand(20261226);
        $pph = DB::table('withholdings')->insertGetId(['name' => 'PPh', 'rate' => 2, 'prepaid_account_id' => $this->akun('1403'), 'payable_account_id' => $this->akun('2105')]);
        $paku = Item::create(['code' => 'PKU', 'name' => 'Paku', 'unit' => 'kg', 'category_id' => ItemCategory::value('id'), 'is_active' => true]);
        $barang = [$this->lampu, $paku, $this->jasa];
        $proses = app(ProsesDokumen::class);
        $formulir = app(FormulirDokumen::class);
        $dokumen = [];
        $hasil = ['berlaku' => 0, 'batal' => 0, 'ditolak' => 0];
        $jenisTerpakai = [];

        $buat = function (Jenis $jenis, array $data) use ($formulir, $proses, &$dokumen, &$hasil, &$jenisTerpakai) {
            $request = Request::create('/', 'POST', $data);
            $request->setUserResolver(fn () => $this->finance);
            $d = $formulir->simpan($jenis, $request, $this->finance);
            $proses->berlakukan($d, $this->finance);
            $dokumen[] = $d;
            $hasil['berlaku']++;
            $jenisTerpakai[$jenis->value] = true;
        };
        $qty = fn () => (string) (mt_rand(1, 300) / 10);
        $harga = fn () => mt_rand(1, 50_000).'.'.mt_rand(0, 99);

        for ($i = 0; $i < 320; $i++) {
            $tgl = CarbonImmutable::parse('2026-01-01')->addDays(min(350, $i + mt_rand(0, 12)))->toDateString();
            $sisi = mt_rand(0, 1) ? Sisi::Jual : Sisi::Beli;
            $umum = ['date' => $tgl, 'contact_id' => $sisi->jual() ? $this->toko->id : $this->pabrik->id];
            $acak = fn (string $tahap) => Jenis::dari($sisi, $tahap)->model()::posted()->inRandomOrder(mt_rand())->first();
            $isian = function (Jenis $j, string $kunci, Model $asal) {
                $request = Request::create('/', 'GET', [$kunci => (string) $asal->id]);

                return app(FormulirDagang::class)->awal($j, $request);
            };
            $langsung = fn (bool $jasa = true) => array_map(fn () => ['item_id' => $barang[mt_rand(0, $jasa ? 2 : 1)]->id, 'qty' => $qty(), 'price' => $harga(), 'discount' => mt_rand(0, 2) ? null : mt_rand(1, 40).'%'], range(1, mt_rand(1, 3)));
            try {
                switch (mt_rand(1, 10)) {
                    case 1:
                        if ($dokumen) {
                            $proses->batalkan($dokumen[array_rand($dokumen)], 'acak', $this->finance);
                            $hasil['batal']++;
                        }
                        break;
                    case 2:
                        $buat(Jenis::dari($sisi, 'pesanan'), $umum + ['discount' => mt_rand(0, 1) ? '7%' : (string) mt_rand(0, 900), 'lines' => $langsung()]);
                        break;
                    case 3:
                    case 4:
                        if ($asal = mt_rand(0, 3) ? $acak('pesanan') : null) {
                            [$d, $baris] = $isian(Jenis::dari($sisi, 'kirim'), 'pesanan', $asal);
                            $baris = array_map(fn ($b) => mt_rand(0, 1) ? $b : ['qty' => bcdiv($b['qty'], '2', 1)] + $b, $baris);
                            $buat(Jenis::dari($sisi, 'kirim'), $umum + ['order_id' => $asal->id, 'warehouse_id' => $this->gudang->id, 'lines' => $baris]);
                        } else {
                            $buat(Jenis::dari($sisi, 'kirim'), $umum + ['warehouse_id' => $this->gudang->id, 'lines' => $langsung(false)]);
                        }
                        break;
                    case 5:
                    case 6:
                        $j = Jenis::dari($sisi, 'faktur');
                        $kunci = ['pengiriman' => 'kirim', 'pesanan' => 'pesanan', '' => ''][$pilih = ['pengiriman', 'pesanan', ''][mt_rand(0, 2)]];
                        if ($kunci && $asal = $acak($kunci)) {
                            [$d, $baris] = $isian($j, $pilih, $asal);
                            $baris = array_map(fn ($b) => (mt_rand(0, 2) ? [] : ['price' => $harga()]) + (mt_rand(0, 2) ? [] : ['qty' => bcdiv($b['qty'], '3', 2)]) + $b, $baris);
                            $buat($j, $umum + ['order_id' => $d->order_id, 'discount' => $d->discount, 'warehouse_id' => $this->gudang->id, 'lines' => $baris]);
                        } else {
                            $buat($j, $umum + ['discount' => (string) mt_rand(0, 500), 'warehouse_id' => $this->gudang->id, 'lines' => $langsung()]);
                        }
                        break;
                    case 7:
                    case 8:
                        if ($f = $acak('faktur')) {
                            $sisa = max(0, Sisa::satuFaktur($f));
                            $bagi = mt_rand(0, $sisa);
                            $buat(Jenis::dari($sisi, 'bayar'), $umum + ['cash_account_id' => $this->akun('1102'), 'amount' => $bagi + (mt_rand(0, 2) ? 0 : mt_rand(1, 9_000)), 'withholding_id' => $pph, 'lines' => [['invoice_id' => $f->id, 'amount' => $bagi - ($potong = mt_rand(0, 1) * intdiv($bagi, 50)), 'withheld' => $potong]]]);
                        }
                        break;
                    case 9:
                        [$kunci, $tahap, $kolom] = mt_rand(0, 2) ? ['faktur', 'faktur', 'invoice'] : ['pengiriman', 'kirim', 'shipment'];
                        if ($asal = $acak($tahap)) {
                            $baris = $asal->lines->map(fn ($l) => [$kolom.'_line_id' => $l->id, 'qty' => mt_rand(0, 1) ? $l->qty : bcdiv($l->qty, '3', 1)])->all();
                            $buat(Jenis::dari($sisi, 'retur'), $umum + [$kolom.'_id' => $asal->id, 'warehouse_id' => $this->gudang->id, 'lines' => $baris]);
                        }
                        break;
                    default:
                        if ($s = Sisa::saldo($sisi)->filter(fn ($s) => $s->sisa > 0)->first()) {
                            $f = Sisa::tagihan($sisi)->get()->filter(fn ($f) => $f->sisa > 0)->first();
                            $pakai = $f && mt_rand(0, 2);
                            $n = $pakai ? min($s->sisa, (int) $f->sisa) : mt_rand(1, $s->sisa);
                            $buat(Jenis::dari($sisi, $pakai ? 'saldo' : 'kembali'), $umum + ['invoice_id' => $f?->id, 'cash_account_id' => $this->akun('1102'), 'lines' => [[$s->jenis.'_id' => $s->id, 'amount' => $n]]]);
                        }
                }
            } catch (ValidationException) {
                $hasil['ditolak']++;
            }
            if ($i % 40 === 39) {
                $this->assertSame([], (new Pemeriksaan)->jalankan(), "putaran $i");
            }
        }

        $this->assertGreaterThan(120, $hasil['berlaku'], json_encode($hasil));
        $this->assertGreaterThan(8, $hasil['batal']);
        $this->assertGreaterThanOrEqual(13, count($jenisTerpakai), json_encode(array_keys($jenisTerpakai)));
        $akhir = CarbonImmutable::today();
        foreach (Sisi::cases() as $s) {
            $this->assertSame($this->saldo($s->tagihan()), (new LaporanDagang)->umur($s, $akhir)['total']);
        }
        $this->assertTrue((new Laporan)->neraca($akhir)['seimbang']);
    }
}
