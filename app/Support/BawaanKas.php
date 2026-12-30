<?php

namespace App\Support;

use App\Models\Account;
use App\Models\CashCategory;

/** Akun dan keperluan bawaan untuk kas dan reimburse. Aman dijalankan berulang; tidak berbuat apa-apa sebelum ada daftar akun. */
final class BawaanKas
{
    /** arah => [nama => kode akun bawaan]. Yang akunnya sudah tidak ada dilewati. */
    private const KEPERLUAN = [
        'out' => ['Bensin, parkir, dan tol' => '6104', 'Makan dan minum' => '6199', 'Alat tulis dan perlengkapan kantor' => '6105', 'Listrik, air, dan internet' => '6103', 'Kirim barang dan dokumen' => '6104',
            'Perbaikan dan servis' => '6107', 'Gaji dan upah' => '6101', 'Sewa' => '6102', 'Promosi' => '6106', 'Biaya bank' => '8101', 'Pengeluaran lain' => '6199'],
        'in' => ['Setoran modal' => '3101', 'Bunga bank' => '7101', 'Pendapatan lain' => '7199'],
    ];

    public static function pasang(): void
    {
        if (! Account::exists()) {
            return;
        }
        if (! Account::where('system_key', 'reimburse')->exists()) {
            $kode = collect(range(2107, 2199))->map(fn ($k) => (string) $k)->diff(Account::pluck('code'))->first();
            Account::create(['code' => $kode, 'name' => 'Utang reimburse', 'group' => 'utang_lancar', 'is_postable' => true, 'is_active' => true, 'system_key' => 'reimburse', 'control' => 'reimburse',
                'parent_id' => Account::where('code', '2100')->where('group', 'utang_lancar')->where('is_postable', false)->value('id')]);
        }
        if (! CashCategory::exists()) {
            $akun = Account::selectable()->where('group', '!=', 'kas_bank')->pluck('id', 'code');
            foreach (self::KEPERLUAN as $arah => $isi) {
                foreach ($isi as $nama => $kode) {
                    if (isset($akun[$kode])) {
                        CashCategory::create(['name' => $nama, 'direction' => $arah, 'account_id' => $akun[$kode], 'is_active' => true]);
                    }
                }
            }
        }
    }
}
