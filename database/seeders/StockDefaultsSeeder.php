<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\ItemCategory;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;

/** Kategori dan gudang pertama. Tidak berbuat apa-apa jika sudah ada. */
class StockDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        if (! ItemCategory::exists()) {
            ItemCategory::create(['name' => 'Umum', 'inventory_account_id' => Account::system('inventory')->id,
                'cogs_account_id' => Account::system('cogs')->id, 'sales_account_id' => Account::system('sales')->id]);
        }
        if (! Warehouse::exists()) {
            Warehouse::create(['code' => 'UTAMA', 'name' => 'Gudang utama']);
        }
    }
}
