<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Support\BawaanKas;
use Illuminate\Database\Seeder;

/** Daftar akun awal. Tidak berbuat apa-apa jika sudah ada akun. */
class ChartOfAccountsSeeder extends Seeder
{
    /** kode, nama, kelompok, induk, kunci sistem, akun kendali. Induk tanpa kunci adalah judul. */
    private const ACCOUNTS = [
        ['1100', 'Kas dan bank', 'kas_bank', null, null, null],
        ['1101', 'Kas kecil', 'kas_bank', '1100', null, null],
        ['1102', 'Bank', 'kas_bank', '1100', null, null],
        ['1200', 'Piutang', 'piutang', null, null, null],
        ['1201', 'Piutang usaha', 'piutang', '1200', 'receivable', true],
        ['1202', 'Piutang karyawan', 'piutang', '1200', null, null],
        ['1300', 'Persediaan', 'persediaan', null, null, null],
        ['1301', 'Persediaan barang', 'persediaan', '1300', 'inventory', true],
        ['1302', 'Barang terkirim belum difakturkan', 'persediaan', '1300', 'delivered', true],
        ['1400', 'Aset lancar lain', 'aset_lancar', null, null, null],
        ['1401', 'Uang muka pemasok', 'aset_lancar', '1400', 'supplier_deposit', true],
        ['1402', 'PPN masukan', 'aset_lancar', '1400', 'vat_in', null],
        ['1403', 'Pajak dibayar di muka', 'aset_lancar', '1400', null, null],
        ['1404', 'Biaya dibayar di muka', 'aset_lancar', '1400', null, null],
        ['1500', 'Aset tetap', 'aset_tetap', null, null, null],
        ['1501', 'Tanah dan bangunan', 'aset_tetap', '1500', null, null],
        ['1502', 'Kendaraan', 'aset_tetap', '1500', null, null],
        ['1503', 'Peralatan', 'aset_tetap', '1500', null, null],
        ['1590', 'Akumulasi penyusutan', 'aset_tetap', '1500', null, null],
        ['2100', 'Utang jangka pendek', 'utang_lancar', null, null, null],
        ['2101', 'Utang usaha', 'utang_lancar', '2100', 'payable', true],
        ['2102', 'Barang diterima belum difakturkan', 'utang_lancar', '2100', 'received', true],
        ['2103', 'Uang muka pelanggan', 'utang_lancar', '2100', 'customer_deposit', true],
        ['2104', 'PPN keluaran', 'utang_lancar', '2100', 'vat_out', null],
        ['2105', 'Utang pajak lain', 'utang_lancar', '2100', null, null],
        ['2106', 'Biaya yang masih harus dibayar', 'utang_lancar', '2100', null, null],
        ['2200', 'Utang jangka panjang', 'utang_panjang', null, null, null],
        ['2201', 'Pinjaman bank', 'utang_panjang', '2200', null, null],
        ['3101', 'Modal', 'ekuitas', null, null, null],
        ['3102', 'Pengambilan pemilik', 'ekuitas', null, null, null],
        ['3103', 'Laba ditahan', 'ekuitas', null, 'retained_earnings', null],
        ['3199', 'Ekuitas saldo awal', 'ekuitas', null, 'opening_equity', null],
        ['4101', 'Penjualan', 'pendapatan', null, 'sales', null],
        ['4102', 'Retur penjualan', 'pendapatan', null, 'sales_return', null],
        ['5101', 'Harga pokok penjualan', 'hpp', null, 'cogs', null],
        ['5102', 'Selisih harga pembelian', 'hpp', null, 'purchase_variance', null],
        ['5103', 'Selisih persediaan', 'hpp', null, 'stock_adjustment', null],
        ['6101', 'Gaji dan upah', 'beban', null, null, null],
        ['6102', 'Sewa', 'beban', null, null, null],
        ['6103', 'Listrik, air, dan internet', 'beban', null, null, null],
        ['6104', 'Transportasi', 'beban', null, null, null],
        ['6105', 'Perlengkapan kantor', 'beban', null, null, null],
        ['6106', 'Pemasaran', 'beban', null, null, null],
        ['6107', 'Pemeliharaan', 'beban', null, null, null],
        ['6108', 'Penyusutan', 'beban', null, null, null],
        ['6199', 'Beban operasional lain', 'beban', null, null, null],
        ['7101', 'Bunga bank', 'pendapatan_lain', null, null, null],
        ['7199', 'Pendapatan lain', 'pendapatan_lain', null, null, null],
        ['8101', 'Biaya admin bank', 'beban_lain', null, 'bank_fee', null],
        ['8102', 'Bunga pinjaman', 'beban_lain', null, null, null],
        ['8103', 'Pajak penghasilan', 'beban_lain', null, null, null],
        ['8199', 'Beban lain', 'beban_lain', null, null, null],
    ];

    public function run(): void
    {
        if (Account::exists()) {
            return;
        }

        $induk = array_filter(array_column(self::ACCOUNTS, 3));
        $id = [];
        foreach (self::ACCOUNTS as [$code, $name, $group, $parent, $system, $control]) {
            $id[$code] = Account::create([
                'code' => $code, 'name' => $name, 'group' => $group, 'parent_id' => $parent ? $id[$parent] : null,
                'is_postable' => ! in_array($code, $induk, true), 'system_key' => $system, 'control' => $control ? $system : null,
            ])->id;
        }
        BawaanKas::pasang();
    }
}
