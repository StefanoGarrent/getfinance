<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            foreach (['inventory', 'cogs', 'sales'] as $akun) {
                $table->foreignId($akun.'_account_id')->constrained('accounts')->restrictOnDelete();
            }
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->string('address', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 200)->index();
            $table->string('kind', 10)->default('goods');
            $table->foreignId('category_id')->constrained('item_categories')->restrictOnDelete();
            $table->string('unit', 20);
            $table->decimal('sell_price', 19, 4)->default(0);
            $table->decimal('min_stock', 18, 4)->default(0);
            $table->boolean('is_active')->default(true);
            $table->decimal('qty', 18, 4)->default(0);
            $table->bigInteger('value')->default(0);
            $table->timestamps();
        });
        DB::statement('ALTER TABLE items ADD CONSTRAINT items_tidak_minus CHECK (qty >= 0 AND value >= 0)');

        Schema::create('item_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->string('name', 20);
            $table->decimal('factor', 18, 4);
            $table->unique(['item_id', 'name']);
        });

        Schema::create('stock_levels', function (Blueprint $table) {
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->decimal('qty', 18, 4)->default(0);
            $table->primary(['item_id', 'warehouse_id']);
        });
        DB::statement('ALTER TABLE stock_levels ADD CONSTRAINT stock_levels_tidak_minus CHECK (qty >= 0)');

        Schema::create('stock_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->decimal('qty', 18, 4);
            $table->bigInteger('value');
            $table->string('number', 60);
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('stock_moves')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->index(['item_id', 'date']);
            $table->index(['source_type', 'source_id']);
        });

        $this->document('opening_stocks', fn (Blueprint $t) => $t->foreignId('warehouse_id')->constrained()->restrictOnDelete());
        $this->lines('opening_stock');

        $this->document('stock_transfers', function (Blueprint $t) {
            $t->foreignId('from_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $t->foreignId('to_warehouse_id')->constrained('warehouses')->restrictOnDelete();
        });
        $this->lines('stock_transfer');

        $this->document('stock_adjustments', function (Blueprint $t) {
            $t->string('direction', 3);
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $t->foreignId('account_id')->constrained()->restrictOnDelete();
        });
        $this->lines('stock_adjustment');

        $this->document('stock_counts', fn (Blueprint $t) => $t->foreignId('warehouse_id')->constrained()->restrictOnDelete());
        $this->lines('stock_count', fn (Blueprint $t) => $t->decimal('system_qty', 18, 4)->nullable());

        // Server yang sudah berjalan langsung punya kategori dan gudang pertama. Pemasangan baru memakai seeder.
        $akun = DB::table('accounts')->whereIn('system_key', ['inventory', 'cogs', 'sales'])->pluck('id', 'system_key');
        if ($akun->count() === 3) {
            DB::table('item_categories')->insert(['name' => 'Umum', 'inventory_account_id' => $akun['inventory'], 'cogs_account_id' => $akun['cogs'],
                'sales_account_id' => $akun['sales'], 'created_at' => now(), 'updated_at' => now()]);
            DB::table('warehouses')->insert(['code' => 'UTAMA', 'name' => 'Gudang utama', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Kolom yang dimiliki semua dokumen, sama dengan tahap 1. */
    private function document(string $name, Closure $extra): void
    {
        Schema::create($name, function (Blueprint $table) use ($name, $extra) {
            $table->id();
            $table->string('number', 50)->nullable()->unique();
            $table->date('date')->index();
            $table->string('status', 10)->default('draft')->index();
            $table->string('memo', 500)->nullable();
            $extra($table);
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('source_app', 30)->nullable();
            $table->string('source_ref', 100)->nullable();
            $table->unique(['source_app', 'source_ref'], $name.'_asal_unik');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->date('reversal_date')->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->foreignId('copied_from_id')->nullable()->constrained($name)->nullOnDelete();
            $table->timestamps();
        });
    }

    private function lines(string $document, ?Closure $extra = null): void
    {
        Schema::create($document.'_lines', function (Blueprint $table) use ($document, $extra) {
            $table->id();
            $table->foreignId($document.'_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->string('unit', 20);
            $table->decimal('factor', 18, 4)->default(1);
            $table->decimal('qty', 18, 4);
            $table->decimal('base_qty', 18, 4);
            $table->decimal('unit_cost', 19, 4)->nullable();
            $table->bigInteger('value')->nullable(); // nilai yang bergerak, diisi saat berlaku
            if ($extra) {
                $extra($table);
            }
        });
    }

    public function down(): void
    {
        foreach (['opening_stock', 'stock_transfer', 'stock_adjustment', 'stock_count'] as $dokumen) {
            Schema::dropIfExists($dokumen.'_lines');
            Schema::dropIfExists($dokumen.'s');
        }
        foreach (['stock_moves', 'stock_levels', 'item_units', 'items', 'warehouses', 'item_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
