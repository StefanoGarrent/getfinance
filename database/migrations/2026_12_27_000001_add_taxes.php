<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taxes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->decimal('rate', 6, 3); // persen
            $table->unsignedSmallInteger('base_num')->default(1); // dasar pengenaan, misalnya 11/12
            $table->unsignedSmallInteger('base_den')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        // PPN mati sampai dinyalakan pengguna di halaman Pajak.
        DB::table('taxes')->insert([
            ['name' => 'PPN 12% (dasar 11/12)', 'rate' => 12, 'base_num' => 11, 'base_den' => 12, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'PPN 12% penuh', 'rate' => 12, 'base_num' => 1, 'base_den' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        foreach (['orders', 'invoices'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('price_includes_tax')->default(false);
                $table->unsignedBigInteger('tax_total')->default(0);
            });
        }
        foreach (['order_lines', 'invoice_lines'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('tax_id')->nullable()->constrained()->restrictOnDelete();
                $table->unsignedBigInteger('tax')->default(0);
            });
        }
        Schema::table('trade_returns', fn (Blueprint $t) => $t->unsignedBigInteger('tax_total')->default(0));
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('deposit_tax_id')->nullable()->constrained('taxes')->restrictOnDelete();
            $table->unsignedBigInteger('deposit_tax')->default(0);
        });
        foreach (['trade_return_lines', 'settlement_lines', 'refund_lines'] as $name) {
            Schema::table($name, fn (Blueprint $t) => $t->unsignedBigInteger('tax')->default(0));
        }
    }

    public function down(): void
    {
        foreach (['trade_return_lines', 'settlement_lines', 'refund_lines'] as $name) {
            Schema::table($name, fn (Blueprint $t) => $t->dropColumn('tax'));
        }
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deposit_tax_id');
            $table->dropColumn('deposit_tax');
        });
        Schema::table('trade_returns', fn (Blueprint $t) => $t->dropColumn('tax_total'));
        foreach (['order_lines', 'invoice_lines'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('tax_id');
                $table->dropColumn('tax');
            });
        }
        foreach (['orders', 'invoices'] as $name) {
            Schema::table($name, fn (Blueprint $t) => $t->dropColumn(['price_includes_tax', 'tax_total']));
        }
        Schema::dropIfExists('taxes');
    }
};
