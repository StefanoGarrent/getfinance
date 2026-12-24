<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Journal;
use App\Models\Setting;
use App\Models\StockAdjustment;
use App\Models\StockCount;
use App\Models\StockMove;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Laporan;
use App\Services\LaporanStok;
use App\Services\Pemeriksaan;
use App\Services\ProsesDokumen;
use App\Support\Kuantitas;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class StokTest extends TestCase
{
    private Warehouse $utama;

    private Warehouse $toko;

    private Item $kabel;

    private User $gudang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->utama = Warehouse::sole();
        $this->toko = Warehouse::create(['code' => 'TOKO', 'name' => 'Toko', 'is_active' => true]);
        $this->kabel = $this->barang('KBL', 'Kabel');
        $this->kabel->units()->create(['name' => 'dus', 'factor' => '12']);
        $this->gudang = User::factory()->role('warehouse')->create();
    }

    private function barang(string $code, string $name): Item
    {
        return Item::create(['code' => $code, 'name' => $name, 'unit' => 'pcs', 'category_id' => ItemCategory::value('id'), 'is_active' => true]);
    }

    private function baris(string $qty, ?string $harga = null, ?Item $item = null, ?string $unit = null): array
    {
        return ['item_id' => ($item ?? $this->kabel)->id, 'qty' => $qty, 'unit_cost' => $harga, 'unit' => $unit];
    }

    private function sesuaikan(string $arah, string $tanggal, string $qty, ?string $harga = null, ?Warehouse $gudang = null): Model
    {
        return $this->catat('penyesuaian-stok', ['direction' => $arah, 'date' => $tanggal, 'warehouse_id' => ($gudang ?? $this->utama)->id, 'lines' => [$this->baris($qty, $harga)]]);
    }

    private function batalkan(Model $d): TestResponse
    {
        return $this->actingAs($this->finance)->post('/dokumen/'.$d::jenis()->slug()."/{$d->id}/batalkan", ['reason' => 'Salah catat']);
    }

    /** @return array{0: string, 1: int} */
    private function posisi(): array
    {
        $i = $this->kabel->fresh();

        return [jumlah($i->qty), $i->value];
    }

    private function saldo(string $key): int
    {
        return (new Laporan)->saldoAkun(Account::system($key));
    }

    public function test_quantities_and_shares_are_exact(): void
    {
        $this->assertSame(['125000', '1', '99999999990000'], array_map(fn ($q) => (string) Kuantitas::int($q), ['12.5', '0.0001', '9999999999']));
        $this->assertSame('-0.5000', Kuantitas::desimal(-5000));
        $this->assertSame([3, 334, 999_999_999_999_999], [Kuantitas::bagian(5, 1, 2), Kuantitas::bagian(1001, 1, 3), Kuantitas::bagian(999_999_999_999_999, 7, 7)]);
        $this->assertSame(['3', '1250'], [Kuantitas::harga('1', '2.5'), Kuantitas::harga('0.5', '2500')]);
        $this->assertSame('0.3333', Kuantitas::dasar('1', '0.33333'));
    }

    public function test_opening_stock_sets_quantity_value_and_journal(): void
    {
        $data = ['warehouse_id' => $this->utama->id, 'lines' => [$this->baris('2', '120000', unit: 'dus')]];
        $d = $this->catat('stok-awal', $data);
        $this->assertSame(['SS/2025/12/0001', '2025-12-31'], [$d->number, $d->date->toDateString()]);
        $this->assertSame(['24', 240_000], $this->posisi());
        $this->assertSame([240_000, 240_000], [$this->saldo('inventory'), $this->saldo('opening_equity')]);

        $this->post('/dokumen/stok-awal', $data + ['post' => 1])->assertSessionHasErrors('lines'); // dobel
        $this->catat('stok-awal', ['warehouse_id' => $this->toko->id] + $data); // gudang lain boleh
        $this->batalkan($d);
        $this->assertSame(['24', 240_000], $this->posisi());
    }

    public function test_average_cost_moves_and_last_piece_takes_the_rest(): void
    {
        $this->sesuaikan('in', '2026-01-05', '10', '1000');
        $this->sesuaikan('in', '2026-01-10', '10', '2000');
        $this->assertSame(['20', 30_000], $this->posisi());
        $keluar = $this->sesuaikan('out', '2026-01-15', '5');
        $this->assertSame(7_500, $keluar->nilai());
        $this->assertSame(['15', 22_500], $this->posisi());
        $this->assertSame(['PT/2026/01/0001', 'PK/2026/01/0001'], [StockAdjustment::first()->number, $keluar->number]);
        $this->assertSame(22_500, $this->saldo('inventory'));

        // 3 barang senilai 1.000: 333 + 334 + 333, tidak ada rupiah tertinggal.
        $this->sesuaikan('out', '2026-01-16', '15');
        $this->sesuaikan('in', '2026-01-17', '3', '333.3333');
        $nilai = array_map(fn () => $this->sesuaikan('out', '2026-01-18', '1')->nilai(), [1, 2, 3]);
        $this->assertSame(1_000, array_sum($nilai));
        $this->assertSame(['0', 0], $this->posisi());
    }

    public function test_adding_without_price_uses_average_and_needs_one(): void
    {
        $data = ['direction' => 'in', 'date' => '2026-01-05', 'warehouse_id' => $this->utama->id, 'lines' => [$this->baris('2')], 'post' => 1];
        $this->actingAs($this->finance)->post('/dokumen/penyesuaian-stok', $data)->assertSessionHasErrors('lines');
        $this->assertSame(0, StockMove::count());
        $this->sesuaikan('in', '2026-01-05', '4', '500');
        $this->assertSame(1_000, $this->sesuaikan('in', '2026-01-06', '2')->nilai());
    }

    public function test_stock_cannot_go_negative_in_a_warehouse_or_on_a_past_date(): void
    {
        $this->sesuaikan('in', '2026-02-10', '10', '1000');
        $tolak = function (array $data, string $pesan) {
            $this->post('/dokumen/penyesuaian-stok', $data + ['direction' => 'out', 'post' => 1])->assertSessionHasErrors('lines');
            $this->assertStringContainsString($pesan, session('errors')->first('lines'));
            $this->assertSame(['10', 10_000], $this->posisi());
        };
        $tolak(['date' => '2026-02-11', 'warehouse_id' => $this->utama->id, 'lines' => [$this->baris('11')]], 'ada 10 pcs, perlu 11');
        $tolak(['date' => '2026-02-11', 'warehouse_id' => $this->toko->id, 'lines' => [$this->baris('1')]], 'di Toko tidak cukup');
        $tolak(['date' => '2026-02-09', 'warehouse_id' => $this->utama->id, 'lines' => [$this->baris('1')]], 'minus pada 09/02/2026');
        $tolak(['date' => '2026-02-11', 'warehouse_id' => $this->utama->id, 'lines' => [$this->baris('6'), $this->baris('6')]], 'tidak cukup');
    }

    public function test_backdated_out_is_rejected_when_value_would_be_wrong_then(): void
    {
        $this->sesuaikan('in', '2026-01-05', '10', '100');
        $this->sesuaikan('in', '2026-01-20', '10', '300');
        $data = ['direction' => 'out', 'date' => '2026-01-10', 'warehouse_id' => $this->utama->id, 'lines' => [$this->baris('10')], 'post' => 1];
        $this->post('/dokumen/penyesuaian-stok', $data)->assertSessionHasErrors('lines');
        $this->assertStringContainsString('tidak sah pada 10/01/2026', session('errors')->first('lines'));
        $this->assertSame(500, $this->catat('penyesuaian-stok', ['lines' => [$this->baris('2.5')]] + $data)->nilai()); // 2,5 × 200
    }

    public function test_transfer_moves_quantity_but_not_value(): void
    {
        $this->sesuaikan('in', '2026-03-01', '10', '1000');
        $jurnal = Journal::count();
        $data = ['date' => '2026-03-02', 'from_warehouse_id' => $this->utama->id, 'to_warehouse_id' => $this->toko->id, 'lines' => [$this->baris('4')]];
        $this->actingAs($this->gudang)->post('/dokumen/pindah-gudang', ['to_warehouse_id' => $this->utama->id] + $data)->assertSessionHasErrors('to_warehouse_id');
        $this->post('/dokumen/pindah-gudang', $data + ['post' => 1])->assertSessionHasNoErrors();
        $t = StockTransfer::sole();
        $this->assertTrue($t->isPosted());
        $this->assertSame([['10', 10_000], $jurnal], [$this->posisi(), Journal::count()]);
        $this->assertSame(['6.0000', '4.0000'], DB::table('stock_levels')->orderBy('warehouse_id')->pluck('qty')->all());
        $this->assertSame(4_000, (new LaporanStok)->nilai(CarbonImmutable::parse('2026-03-02'), $this->toko)['total']);

        $this->sesuaikan('out', '2026-03-03', '1', gudang: $this->toko);
        $this->batalkan($t)->assertSessionHasErrors('lines');
        $this->assertStringContainsString('sudah dipakai', session('errors')->first('lines'));
        $this->batalkan(StockAdjustment::latest('id')->first());
        $this->batalkan($t);
        $this->assertTrue($t->fresh()->isVoid());
    }

    public function test_count_compares_with_stock_on_its_date(): void
    {
        $paku = $this->barang('PKU', 'Paku');
        $baut = $this->barang('BUT', 'Baut');
        $this->catat('stok-awal', ['warehouse_id' => $this->utama->id, 'lines' => [$this->baris('10', '1000'), $this->baris('5', '200', $paku), $this->baris('7', '50', $baut)]]);
        $this->sesuaikan('out', '2026-05-20', '4');

        // Dihitung per 10 Mei, sebelum 4 barang keluar. Baut tidak dihitung, jadi tidak berubah.
        $o = $this->catat('stok-opname', ['date' => '2026-05-10', 'warehouse_id' => $this->utama->id, 'lines' => [$this->baris('8'), $this->baris('0', null, $paku), $this->baris('', null, $baut)]]);
        $this->assertSame([['10.0000', -2_000], ['5.0000', -1_000]], $o->lines()->get()->map(fn ($l) => [$l->system_qty, $l->value])->all());
        $this->assertSame(['4', 4_000], $this->posisi());
        $this->assertSame(['0.0000', '7.0000'], [$paku->fresh()->qty, $baut->fresh()->qty]);
        $this->assertSame(7_000, $this->saldo('stock_adjustment'));

        $this->post('/dokumen/stok-opname', ['date' => '2026-05-11', 'warehouse_id' => $this->utama->id, 'lines' => [$this->baris('1'), $this->baris('2')]])->assertSessionHasErrors('lines.0.item_id');
        $sama = $this->catat('stok-opname', ['date' => '2026-05-21', 'warehouse_id' => $this->utama->id, 'lines' => [$this->baris('4')]]);
        $this->assertSame(0, $sama->journals()->count()); // tidak ada selisih
        $this->batalkan($sama);
        $this->batalkan($o);
        $this->assertSame(['6', 6_000], $this->posisi());
    }

    public function test_voiding_incoming_after_average_changed_limits_the_value(): void
    {
        $masuk = $this->sesuaikan('in', '2026-01-05', '4', '1000');
        $this->sesuaikan('in', '2026-01-10', '16', '100');
        $this->sesuaikan('out', '2026-01-15', '10'); // 5.600 × 10 ÷ 20 = 2.800
        $this->batalkan($masuk);
        $this->assertTrue($masuk->fresh()->isVoid());
        $this->assertSame(['6', 0], $this->posisi());
        $this->assertSame(0, $this->saldo('inventory'));
        $this->assertSame(-1_200, $this->saldo('purchase_variance')); // 4.000 - 2.800

        // Transaksi berikutnya tidak ikut terhalang sisa pembatalan itu.
        $this->sesuaikan('in', '2026-01-04', '1', '10');
        $this->assertSame(['7', 10], $this->posisi());
    }

    public function test_voiding_incoming_that_was_used_is_rejected(): void
    {
        $masuk = $this->sesuaikan('in', '2026-01-05', '4', '1000');
        $this->sesuaikan('out', '2026-01-06', '3');
        $this->batalkan($masuk)->assertSessionHasErrors('lines');
        $this->assertStringContainsString('Sisa di Gudang utama 1 pcs, perlu 4', session('errors')->first('lines'));
        $this->assertTrue($masuk->fresh()->isPosted());
    }

    public function test_void_in_closed_period_uses_today_for_stock_too(): void
    {
        $masuk = $this->sesuaikan('in', '2026-01-05', '4', '1000');
        $this->post('/periode', ['month' => '2026-01'])->assertSessionHas('success');
        $this->batalkan($masuk);
        $this->assertSame(['2026-01-05', '2026-12-23'], StockMove::orderBy('id')->get()->map(fn ($m) => $m->date->toDateString())->all());
        $this->assertSame(4_000, (new LaporanStok)->nilai(CarbonImmutable::parse('2026-01-31'), null)['total']);
    }

    public function test_warehouse_role_drafts_but_finance_posts_and_costs_stay_hidden(): void
    {
        $this->sesuaikan('in', '2026-01-05', '10', '1234');
        $data = ['direction' => 'in', 'date' => '2026-01-06', 'warehouse_id' => $this->utama->id, 'account_id' => $this->akun('4101'), 'lines' => [$this->baris('1', '9999')], 'post' => 1];
        $this->actingAs($this->gudang)->post('/dokumen/penyesuaian-stok', $data)->assertSessionHasNoErrors();
        $d = StockAdjustment::latest('id')->first();
        $this->assertSame([true, null, Account::system('stock_adjustment')->id], [$d->isDraft(), $d->lines()->value('unit_cost'), $d->account_id]);
        $url = "/dokumen/penyesuaian-stok/{$d->id}";
        $this->post("$url/berlakukan")->assertForbidden();

        // Harga dari keuangan tidak hilang saat gudang mengubah jumlah.
        $this->actingAs($this->finance)->put($url, ['lines' => [$this->baris('1', '2000')]] + ['post' => 0] + $data)->assertSessionHasNoErrors();
        $this->actingAs($this->gudang)->put($url, ['lines' => [$this->baris('2')]] + $data)->assertSessionHasNoErrors();
        $this->assertSame(['2.0000', '2000.0000'], [$d->lines()->value('qty'), $d->lines()->value('unit_cost')]);
        $this->actingAs($this->finance)->post("$url/berlakukan");
        $this->assertSame(4_000, $d->fresh()->nilai());

        $this->actingAs($this->gudang);
        $id = StockAdjustment::first()->id;
        foreach (["/dokumen/penyesuaian-stok/$id", "/dokumen/penyesuaian-stok/$id/cetak", '/dokumen/penyesuaian-stok', '/barang', "/barang/{$this->kabel->id}", '/laporan/kartu-stok', '/laporan/kartu-stok/csv?from=2026-01-01', '/barang/csv', '/cari?q=PT', '/dokumen/penyesuaian-stok/csv', '/'] as $u) {
            $r = $this->get($u)->assertOk();
            $isi = str_replace('.', '', $r->baseResponse instanceof StreamedResponse ? $r->streamedContent() : $r->getContent());
            foreach (['1234', '12340', 'HPP'] as $rahasia) {
                $this->assertStringNotContainsString($rahasia, $isi, $u);
            }
        }
        $this->post("/dokumen/penyesuaian-stok/$id/batalkan", ['reason' => 'coba'])->assertForbidden();
        $this->get('/laporan/nilai-persediaan')->assertForbidden();
        $this->actingAs(User::factory()->role('sales')->create())->get("/dokumen/penyesuaian-stok/$id")->assertForbidden();
    }

    public function test_item_form_and_its_protections(): void
    {
        $this->actingAs($this->gudang);
        $data = ['code' => 'LMP', 'name' => 'Lampu', 'kind' => 'goods', 'category_id' => ItemCategory::value('id'), 'unit' => 'pcs', 'sell_price' => '15000.5', 'min_stock' => '5', 'units' => [['name' => 'dus', 'factor' => '24'], ['name' => '', 'factor' => '']]];
        $this->post('/barang', ['units' => [['name' => 'PCS', 'factor' => '2']]] + $data)->assertSessionHasErrors('units.0.name');
        $this->post('/barang', ['units' => [['name' => 'dus', 'factor' => '0']]] + $data)->assertSessionHasErrors('units.0.name');
        $this->post('/barang', ['code' => 'KBL'] + $data)->assertSessionHasErrors('code');
        $this->post('/barang', $data + ['qty' => 99, 'value' => 99])->assertSessionHasNoErrors();
        $lampu = Item::where('code', 'LMP')->sole();
        $this->assertSame(['0.0000', 0, 1], [$lampu->fresh()->qty, $lampu->fresh()->value, $lampu->units()->count()]);
        $this->assertTrue($lampu->fresh()->isLow());
        $this->get('/barang?stok=menipis')->assertSee('Lampu')->assertDontSee('Kabel');
        $this->get("/barang/{$lampu->id}/edit")->assertOk();
        $this->get('/')->assertSee('Lampu');

        $this->sesuaikan('in', '2026-01-05', '10', '100');
        $kabel = ['code' => 'KBL', 'name' => 'Kabel', 'is_active' => 1] + $data;
        $this->put("/barang/{$this->kabel->id}", ['unit' => 'm', 'units' => []] + $kabel)->assertSessionHasErrors('unit');
        $this->put("/barang/{$this->kabel->id}", ['is_active' => 0] + $kabel)->assertSessionHasErrors('is_active');
        $this->delete("/barang/{$this->kabel->id}")->assertSessionHas('error');
        $this->delete("/barang/{$lampu->id}")->assertSessionHas('success');
        $this->put("/gudang/{$this->utama->id}", ['code' => 'UTAMA', 'name' => 'Utama'])->assertSessionHasErrors('is_active');
        $this->delete("/gudang/{$this->utama->id}")->assertSessionHas('error');
        $this->delete("/gudang/{$this->toko->id}")->assertSessionHas('success');
        foreach (['/barang', "/barang/{$this->kabel->id}", '/gudang', "/gudang/{$this->utama->id}/edit", '/barang?q[]=x&category_id=abc'] as $u) {
            $this->get($u)->assertOk();
        }
    }

    public function test_category_with_its_own_inventory_account(): void
    {
        $khusus = Account::create(['code' => '1310', 'name' => 'Persediaan alat', 'group' => 'persediaan', 'is_postable' => true, 'is_active' => true]);
        $data = ['name' => 'Alat', 'inventory_account_id' => $khusus->id, 'cogs_account_id' => $this->akun('5101'), 'sales_account_id' => $this->akun('4101')];
        $this->actingAs($this->finance)->post('/kategori', ['inventory_account_id' => $this->akun('1302')] + $data)->assertSessionHasErrors('inventory_account_id');
        $this->post('/kategori', $data)->assertSessionHasNoErrors();
        $this->assertSame('inventory', $khusus->fresh()->control);
        $alat = ItemCategory::where('name', 'Alat')->sole();
        $this->kabel->update(['category_id' => $alat->id]);

        $this->sesuaikan('in', '2026-01-05', '10', '100');
        $this->assertSame([1_000, 0], [(new Laporan)->saldoAkun($khusus), $this->saldo('inventory')]);
        $this->put("/kategori/{$alat->id}", ['inventory_account_id' => $this->akun('1301')] + $data)->assertSessionHasErrors('inventory_account_id');
        $this->put("/barang/{$this->kabel->id}", ['code' => 'KBL', 'name' => 'Kabel', 'kind' => 'goods', 'unit' => 'pcs', 'is_active' => 1, 'category_id' => ItemCategory::where('name', 'Umum')->value('id')])->assertSessionHasErrors('category_id');
        $this->post('/dokumen/jurnal-umum', $this->dataJurnal('2026-01-05', ['1310' => [5, 0], '4101' => [0, 5]]))->assertSessionHasErrors('lines.0.account_id');

        $terpakai = Account::create(['code' => '1311', 'name' => 'Lain', 'group' => 'persediaan', 'is_postable' => true, 'is_active' => true]);
        $this->catat('jurnal-umum', $this->dataJurnal('2026-01-05', ['1311' => [5, 0], '4101' => [0, 5]]));
        $this->post('/kategori', ['name' => 'Baru', 'inventory_account_id' => $terpakai->id] + $data)->assertSessionHasErrors('inventory_account_id');
        $this->delete("/kategori/{$alat->id}")->assertSessionHas('error');
        foreach (['/kategori', '/kategori/baru', "/kategori/{$alat->id}/edit"] as $u) {
            $this->get($u)->assertOk();
        }
    }

    public function test_reports_agree_with_the_ledger(): void
    {
        $this->sesuaikan('in', '2026-01-05', '10', '1000');
        $this->sesuaikan('in', '2026-02-05', '2.5', '3000', $this->toko);
        $this->sesuaikan('out', '2026-02-10', '5');
        $kartu = (new LaporanStok)->kartu($this->kabel, null, CarbonImmutable::parse('2026-02-01'), CarbonImmutable::parse('2026-02-28'), true);
        $this->assertSame('10.0000', $kartu['baris'][0]['sel'][5]);
        $this->assertSame([Kuantitas::int('7.5'), 10_500], array_values($kartu['total']));
        $this->assertSame(10_500, (new LaporanStok)->nilai(CarbonImmutable::parse('2026-02-28'), null)['total']);
        $this->assertSame(10_500, $this->saldo('inventory'));
        $this->get('/laporan/kartu-stok?from=2026-01-01&item_id='.$this->kabel->id)->assertSee('2,5')->assertSee('Stok awal');
        $this->get('/laporan/stok-gudang')->assertSee('Toko')->assertSee('7,5');
        $this->assertStringContainsString('7.5', $this->get('/laporan/stok-gudang/csv')->streamedContent());
        foreach (StockAdjustment::all() as $d) {
            $this->get("/dokumen/penyesuaian-stok/{$d->id}")->assertOk();
            $this->get("/dokumen/penyesuaian-stok/{$d->id}/cetak")->assertOk();
        }
    }

    public function test_nightly_check_notices_broken_stock(): void
    {
        $this->sesuaikan('in', '2026-01-05', '10', '1000');
        $this->periksaDiAkhir = false;
        DB::table('items')->where('id', $this->kabel->id)->update(['value' => 9_999]);
        $masalah = implode(' ', (new Pemeriksaan)->jalankan());
        $this->assertStringContainsString('Stok Kabel tidak sama', $masalah);
        $this->assertStringContainsString('di buku besar Rp 10.000, sedangkan nilai stoknya Rp 9.999', $masalah);
    }

    public function test_start_date_is_locked_once_stock_moves(): void
    {
        $this->catat('stok-awal', ['warehouse_id' => $this->utama->id, 'lines' => [$this->baris('1', '0')]]); // tanpa nilai, tanpa jurnal
        $this->assertSame(0, Journal::count());
        $this->actingAs($this->admin)->put('/perusahaan', ['company_name' => 'X', 'start_date' => '2026-02-01'])->assertSessionHasErrors('start_date');
        $this->assertSame('2026-01-01', Setting::startDate()->toDateString());
    }

    /** Ratusan transaksi acak, termasuk tanggal mundur dan pembatalan. Pemeriksaan berjalan lagi di tearDown. */
    public function test_random_transactions_always_reconcile(): void
    {
        mt_srand(20261224);
        $barang = [$this->kabel, $this->barang('B', 'Paku'), $this->barang('C', 'Baut')];
        $gudang = [$this->utama->id, $this->toko->id];
        $proses = app(ProsesDokumen::class);
        $umum = ['status' => 'draft', 'created_by' => $this->finance->id];
        $berhasil = ['posted' => 0, 'void' => 0, 'ditolak' => 0];
        $dokumen = [];

        for ($i = 0; $i < 260; $i++) {
            $tanggal = CarbonImmutable::parse('2026-01-01')->addDays(min(350, intdiv($i * 3, 4) + mt_rand(-25, 25) + 25));
            [$a, $b] = mt_rand(0, 1) ? $gudang : array_reverse($gudang);
            $aksi = mt_rand(1, 100);
            try {
                if ($aksi <= 22 && $dokumen) {
                    $proses->batalkan($dokumen[array_rand($dokumen)], 'acak', $this->finance);
                    $berhasil['void']++;

                    continue;
                }
                $d = match (true) {
                    $aksi <= 55 => StockAdjustment::create($umum + ['date' => $tanggal, 'direction' => 'in', 'warehouse_id' => $a, 'account_id' => $this->akun('5103')]),
                    $aksi <= 78 => StockAdjustment::create($umum + ['date' => $tanggal, 'direction' => 'out', 'warehouse_id' => $a, 'account_id' => $this->akun('5103')]),
                    $aksi <= 90 => StockTransfer::create($umum + ['date' => $tanggal, 'from_warehouse_id' => $a, 'to_warehouse_id' => $b]),
                    default => StockCount::create($umum + ['date' => $tanggal, 'warehouse_id' => $a]),
                };
                foreach ((array) array_rand($barang, mt_rand(1, 2)) as $n) {
                    $qty = Kuantitas::desimal(mt_rand(1, 400_000));
                    $d->lines()->create(['item_id' => $barang[$n]->id, 'unit' => 'pcs', 'factor' => 1, 'qty' => $qty, 'base_qty' => $qty, 'unit_cost' => $aksi <= 55 && $aksi > 22 ? mt_rand(1, 90_000).'.'.mt_rand(0, 9) : null]);
                }
                $proses->berlakukan($d, $this->finance);
                $dokumen[] = $d;
                $berhasil['posted']++;
            } catch (ValidationException) {
                $berhasil['ditolak']++;
            }
            if ($i % 65 === 0) {
                $this->assertSame([], (new Pemeriksaan)->jalankan());
            }
        }

        $this->assertGreaterThan(100, $berhasil['posted']);
        $this->assertGreaterThan(15, $berhasil['void']);
        foreach (StockMove::selectRaw('item_id, date, SUM(SUM(value)) OVER (PARTITION BY item_id ORDER BY date) as nilai, SUM(SUM(qty)) OVER (PARTITION BY item_id ORDER BY date) as jumlah')->groupBy('item_id', 'date')->get() as $r) {
            $this->assertGreaterThanOrEqual(0, (int) $r->nilai);
            $this->assertGreaterThanOrEqual(0, Kuantitas::int($r->jumlah));
        }
    }
}
