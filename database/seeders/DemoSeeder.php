<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\CashEntry;
use App\Models\CashTransfer;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Journal;
use App\Models\ManualJournal;
use App\Models\OpeningEntry;
use App\Models\OpeningStock;
use App\Models\Setting;
use App\Models\StockCount;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ProsesDokumen;
use Illuminate\Database\Seeder;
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
        $draf = CashEntry::create($umum + ['direction' => 'out', 'date' => today(), 'party' => 'Bengkel Jaya', 'memo' => 'Servis kendaraan', 'cash_account_id' => $akun['1101'], 'total' => 850_000]);
        $draf->lines()->create(['account_id' => $akun['6107'], 'amount' => 850_000]);
    }
}
