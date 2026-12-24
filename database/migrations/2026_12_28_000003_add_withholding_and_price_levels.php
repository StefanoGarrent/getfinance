<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Daftarnya kosong sampai diisi pengguna di halaman Pajak, jadi PPh tidak muncul di formulir sebelum diperlukan.
        Schema::create('withholdings', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->decimal('rate', 6, 3);
            $table->foreignId('prepaid_account_id')->constrained('accounts')->restrictOnDelete(); // dipotong pelanggan
            $table->foreignId('payable_account_id')->constrained('accounts')->restrictOnDelete(); // kita potong dari pemasok
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('withholding_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('withheld')->default(0);
            $table->string('withholding_ref', 100)->nullable();
        });
        Schema::table('payment_lines', fn (Blueprint $table) => $table->unsignedBigInteger('withheld')->default(0));

        Schema::create('price_levels', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->timestamps();
        });
        Schema::create('item_prices', function (Blueprint $table) {
            $table->foreignId('price_level_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->decimal('price', 19, 4);
            $table->primary(['price_level_id', 'item_id']);
        });
        Schema::table('contacts', fn (Blueprint $table) => $table->foreignId('price_level_id')->nullable()->constrained()->restrictOnDelete());
    }

    public function down(): void
    {
        Schema::table('contacts', fn (Blueprint $table) => $table->dropConstrainedForeignId('price_level_id'));
        Schema::dropIfExists('item_prices');
        Schema::dropIfExists('price_levels');
        Schema::table('payment_lines', fn (Blueprint $table) => $table->dropColumn('withheld'));
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('withholding_id');
            $table->dropColumn(['withheld', 'withholding_ref']);
        });
        Schema::dropIfExists('withholdings');
    }
};
