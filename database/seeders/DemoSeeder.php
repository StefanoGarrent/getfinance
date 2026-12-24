<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\CashEntry;
use App\Models\CashTransfer;
use App\Models\Contact;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Jenis;
use App\Models\Journal;
use App\Models\ManualJournal;
use App\Models\OpeningEntry;
use App\Models\OpeningStock;
use App\Models\Setting;
use App\Models\StockCount;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\FormulirDokumen;
use App\Services\ProsesDokumen;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use RuntimeException;

/** Data contoh setahun untuk percobaan di komputer sendiri. */
class DemoSeeder extends Seeder
{
    public function run(ProsesDokumen $proses): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Data contoh tidak boleh dipasang di server.');
        }
        $this->call(DatabaseSeeder::class);
        if (Journal::exists()) {
            return;
        }

        $user = User::firstOrFail();
        $akun = Account::pluck('id', 'code');
        $umum = ['status' => 'draft', 'created_by' => $user->id];
        $mulai = today()->toImmutable()->startOfYear();
        Setting::put('start_date', $mulai->toDateString());
        Setting::put('company_name', 'PT Contoh Usaha');

        $saldo = OpeningEntry::create($umum + ['date' => $mulai->subDay(), 'memo' => 'Saldo awal']);
        $saldo->lines()->createMany([
            ['account_id' => $akun['1101'], 'debit' => 5_000_000, 'credit' => 0], ['account_id' => $akun['1102'], 'debit' => 150_000_000, 'credit' => 0],
            ['account_id' => $akun['1502'], 'debit' => 180_000_000, 'credit' => 0], ['account_id' => $akun['3101'], 'debit' => 0, 'credit' => 300_000_000],
        ]);
        $proses->berlakukan($saldo, $user);

        $kas = function (string $arah, $tanggal, string $pihak, string $memo, array $baris) use ($umum, $akun, $proses, $user) {
            $d = CashEntry::create($umum + ['direction' => $arah, 'date' => $tanggal, 'party' => $pihak, 'memo' => $memo, 'cash_account_id' => $akun['1102'], 'total' => array_sum($baris)]);
            $d->lines()->createMany(collect($baris)->map(fn ($n, $kode) => ['account_id' => $akun[$kode], 'amount' => $n])->values()->all());
            $proses->berlakukan($d, $user);
        };
        for ($b = $mulai, $i = 0; $b->endOfMonth()->isPast(); $b = $b->addMonth(), $i++) {
            $kas('in', $b->addDays(9), 'CV Maju Bersama', 'Pendapatan proyek', ['4101' => 42_000_000 + ($i * 7 % 5) * 6_500_000]);
            $kas('out', $b->addDays(24), 'Karyawan', 'Gaji bulanan', ['6101' => 24_000_000 + $i * 400_000]);
            $kas('out', $b->addDays(4), 'Pengelola gedung', 'Sewa dan listrik', ['6102' => 6_000_000, '6103' => 1_250_000 + ($i % 3) * 180_000]);
            $j = ManualJournal::create($umum + ['date' => $b->endOfMonth(), 'memo' => 'Penyusutan kendaraan']);
            $j->lines()->createMany([['account_id' => $akun['6108'], 'debit' => 3_000_000, 'credit' => 0], ['account_id' => $akun['1590'], 'debit' => 0, 'credit' => 3_000_000]]);
            $proses->berlakukan($j, $user);
        }
        $t = CashTransfer::create($umum + ['date' => $mulai->addDays(5), 'memo' => 'Isi kas kecil', 'from_id' => $akun['1102'], 'to_id' => $akun['1101'], 'amount' => 3_000_000, 'fee' => 6_500, 'fee_account_id' => $akun['8101']]);
        $proses->berlakukan($t, $user);
        $gudang = Warehouse::firstOrFail();
        $toko = Warehouse::create(['code' => 'TOKO', 'name' => 'Toko', 'is_active' => true]);
        $barang = collect([['LMP-01', 'Lampu LED 12 watt', 'pcs', 28_000, 45_000, 120, 40], ['KBL-25', 'Kabel NYM 2x2,5', 'meter', 11_500, 17_500, 350.5, 100],
            ['STK-02', 'Stop kontak 2 lubang', 'pcs', 16_000, 27_500, 18, 20], ['PIP-20', 'Pipa conduit 20 mm', 'batang', 9_250, 15_000, 80, 25]])->map(function ($b) {
                $item = Item::create(['code' => $b[0], 'name' => $b[1], 'unit' => $b[2], 'sell_price' => $b[4], 'min_stock' => $b[6], 'category_id' => ItemCategory::value('id'), 'is_active' => true]);

                return [$item, $b[3], $b[5]];
            });
        $barang[0][0]->units()->create(['name' => 'dus', 'factor' => 24]);
        $stok = OpeningStock::create($umum + ['date' => $mulai->subDay(), 'memo' => 'Stok awal', 'warehouse_id' => $gudang->id]);
        foreach ($barang as [$item, $harga, $qty]) {
            $stok->lines()->create(['item_id' => $item->id, 'unit' => $item->unit, 'factor' => 1, 'qty' => $qty, 'base_qty' => $qty, 'unit_cost' => $harga]);
        }
        $proses->berlakukan($stok, $user);
        $pindah = StockTransfer::create($umum + ['date' => $mulai->addDays(14), 'memo' => 'Isi toko', 'from_warehouse_id' => $gudang->id, 'to_warehouse_id' => $toko->id]);
        $pindah->lines()->create(['item_id' => $barang[0][0]->id, 'unit' => 'dus', 'factor' => 24, 'qty' => 2, 'base_qty' => 48]);
        $proses->berlakukan($pindah, $user);
        $opname = StockCount::create($umum + ['date' => today(), 'memo' => 'Opname akhir tahun', 'warehouse_id' => $gudang->id]);
        $opname->lines()->create(['item_id' => $barang[1][0]->id, 'unit' => 'meter', 'factor' => 1, 'qty' => 344, 'base_qty' => 344]);
        $this->dagang($user, $barang->pluck(0)->all());
        $draf = CashEntry::create($umum + ['direction' => 'out', 'date' => today(), 'party' => 'Bengkel Jaya', 'memo' => 'Servis kendaraan', 'cash_account_id' => $akun['1101'], 'total' => 850_000]);
        $draf->lines()->create(['account_id' => $akun['6107'], 'amount' => 850_000]);
    }

    /** Siklus jual dan beli contoh, lewat formulir yang sama dengan pengguna. */
    private function dagang(User $user, array $barang): void
    {
        $jasa = Item::create(['code' => 'JSA-01', 'name' => 'Jasa pemasangan', 'kind' => 'service', 'unit' => 'titik', 'sell_price' => 75_000, 'category_id' => ItemCategory::value('id'), 'is_active' => true]);
        $toko = Contact::create(['code' => 'PLG-001', 'name' => 'Toko Terang Jaya', 'is_customer' => true, 'phone' => '0812-0000-1111', 'address' => "Jl. Merdeka 10\nBandung", 'terms' => 30, 'is_active' => true]);
        $proyek = Contact::create(['code' => 'PLG-002', 'name' => 'PT Bangun Sentosa', 'is_customer' => true, 'terms' => 14, 'is_active' => true]);
        $pabrik = Contact::create(['code' => 'PMS-001', 'name' => 'CV Sumber Listrik', 'is_supplier' => true, 'terms' => 30, 'is_active' => true]);
        $gudang = Warehouse::firstOrFail()->id;
        $bank = Account::where('code', '1102')->value('id');
        $formulir = app(FormulirDokumen::class);
        $proses = app(ProsesDokumen::class);
        $catat = function (Jenis $jenis, Contact $kontak, int $hariLalu, array $isi, bool $berlaku = true) use ($formulir, $proses, $user) {
            $request = Request::create('/', 'POST', $isi + ['contact_id' => $kontak->id, 'date' => today()->subDays($hariLalu)->toDateString()]);
            $d = $formulir->simpan($jenis, $request, $user);
            $berlaku && $proses->berlakukan($d, $user);

            return $d;
        };
        $l = fn (Item $i, string $qty, string $harga, array $lain = []) => ['item_id' => $i->id, 'qty' => $qty, 'price' => $harga] + $lain;
        $dari = fn ($d, string $kunci) => $d->lines()->get()->map(fn ($b) => [$kunci => $b->id, 'qty' => $b->qty, 'price' => $b->price, 'discount' => $b->discount])->all();

        $pb = $catat(Jenis::PesananBeli, $pabrik, 50, ['lines' => [$l($barang[0], '10', '660000', ['unit' => 'dus']), $l($barang[2], '50', '15500')]]);
        $tb = $catat(Jenis::Penerimaan, $pabrik, 47, ['order_id' => $pb->id, 'warehouse_id' => $gudang, 'reference' => 'SJ-8812', 'lines' => $dari($pb, 'order_line_id')]);
        $harga = $pb->lines()->pluck('price')->all();
        $fb = $catat(Jenis::FakturBeli, $pabrik, 45, ['order_id' => $pb->id, 'reference' => 'INV/2210', 'lines' => array_map(fn ($b, $h) => ['price' => $h] + $b, $dari($tb, 'shipment_line_id'), $harga)]);
        $catat(Jenis::Bayar, $pabrik, 20, ['cash_account_id' => $bank, 'amount' => 4_000_000, 'lines' => [['invoice_id' => $fb->id, 'amount' => 4_000_000]]]);

        $lama = $catat(Jenis::FakturJual, $proyek, 40, ['warehouse_id' => $gudang, 'reference' => 'PO-771', 'lines' => [$l($barang[1], '120', '17500'), $l($jasa, '8', '75000')]]);
        $catat(Jenis::TerimaBayar, $proyek, 30, ['cash_account_id' => $bank, 'amount' => 1_500_000, 'lines' => [['invoice_id' => $lama->id, 'amount' => 1_500_000]]]);
        $pn = $catat(Jenis::Penawaran, $toko, 15, ['discount' => '5%', 'due_date' => today()->addDays(15)->toDateString(), 'lines' => [$l($barang[0], '3', '1050000', ['unit' => 'dus']), $l($barang[3], '40', '15000', ['discount' => '10%'])]]);
        $pj = $catat(Jenis::PesananJual, $toko, 12, ['quote_id' => $pn->id, 'discount' => '5%', 'lines' => $pn->lines()->get()->map(fn ($b) => $b->only('item_id', 'unit', 'qty', 'price', 'discount'))->all()]);
        $kirim = array_map(fn ($b, $q) => ['qty' => $q] + $b, $dari($pj, 'order_line_id'), ['2', '40']);
        $sj = $catat(Jenis::Pengiriman, $toko, 8, ['order_id' => $pj->id, 'warehouse_id' => $gudang, 'lines' => $kirim]);
        $harga = $pj->lines()->get(['price', 'discount']);
        $fj = $catat(Jenis::FakturJual, $toko, 7, ['order_id' => $pj->id, 'discount' => '5%', 'lines' => array_map(fn ($b, $i) => ['price' => $harga[$i]->price, 'discount' => $harga[$i]->discount] + $b, $dari($sj, 'shipment_line_id'), [0, 1])]);
        $catat(Jenis::TerimaBayar, $toko, 2, ['cash_account_id' => $bank, 'amount' => 3_000_000, 'lines' => [['invoice_id' => $fj->id, 'amount' => $fj->total]]]);
        $catat(Jenis::FakturJual, $toko, 1, ['warehouse_id' => $gudang, 'lines' => [$l($barang[0], '6', '45000')]]);
        $catat(Jenis::PesananJual, $proyek, 0, ['lines' => [$l($barang[1], '50', '17500')]], false);
    }
}
