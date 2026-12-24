<?php

use App\Support\SkemaDokumen;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 200)->index();
            $table->boolean('is_customer')->default(false);
            $table->boolean('is_supplier')->default(false);
            $table->string('person', 150)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('email', 200)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('npwp', 50)->nullable();
            $table->unsignedSmallInteger('terms')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // kind: quote, sales, purchase
        SkemaDokumen::buat('orders', function (Blueprint $t) {
            $this->kepala($t);
            $t->foreignId('quote_id')->nullable()->constrained('orders')->restrictOnDelete();
            $t->date('due_date')->nullable();
            $this->nilai($t);
            $t->timestamp('closed_at')->nullable();
        });
        Schema::create('order_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $this->baris($t);
            $this->harga($t);
        });

        SkemaDokumen::buat('shipments', function (Blueprint $t) {
            $this->kepala($t);
            $t->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $t->string('reference', 100)->nullable();
        });
        Schema::create('shipment_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_line_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $this->baris($t);
            $t->decimal('price', 19, 4)->nullable(); // perkiraan harga penerimaan tanpa pesanan
            $t->bigInteger('value')->default(0); // nilai yang bergerak, diisi saat berlaku
        });

        SkemaDokumen::buat('invoices', function (Blueprint $t) {
            $this->kepala($t);
            $t->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained()->restrictOnDelete();
            $t->date('due_date');
            $t->string('reference', 100)->nullable();
            $t->boolean('is_opening')->default(false);
            $this->nilai($t);
        });
        Schema::create('invoice_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_line_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('shipment_line_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('item_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('account_id')->nullable()->constrained()->restrictOnDelete();
            $this->baris($t);
            $this->harga($t);
            $t->bigInteger('cost')->default(0); // HPP (jual) atau nilai penerimaan yang dilunasi (beli), diisi saat berlaku
        });

        SkemaDokumen::buat('trade_returns', function (Blueprint $t) {
            $this->kepala($t);
            $t->foreignId('invoice_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('shipment_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('total')->default(0);
            $t->unsignedBigInteger('applied')->default(0); // mengurangi sisa faktur
            $t->unsignedBigInteger('credit')->default(0); // kelebihannya, menjadi saldo kredit
        });
        Schema::create('trade_return_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trade_return_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_line_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('shipment_line_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('item_id')->nullable()->constrained()->restrictOnDelete();
            $this->baris($t);
            $t->unsignedBigInteger('net')->default(0);
            $t->bigInteger('cost')->default(0);
        });

        SkemaDokumen::buat('payments', function (Blueprint $t) {
            $this->kepala($t);
            $t->foreignId('cash_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $t->foreignId('discount_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $t->string('reference', 100)->nullable();
            $t->boolean('is_opening')->default(false);
            $t->unsignedBigInteger('amount');
            $t->unsignedBigInteger('deposit')->default(0); // yang tidak dialokasikan menjadi uang muka
        });
        Schema::create('payment_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('amount')->default(0);
            $t->unsignedBigInteger('discount')->default(0);
        });

        SkemaDokumen::buat('settlements', function (Blueprint $t) {
            $this->kepala($t);
            $t->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('total')->default(0);
        });
        SkemaDokumen::buat('refunds', function (Blueprint $t) {
            $this->kepala($t);
            $t->foreignId('cash_account_id')->constrained('accounts')->restrictOnDelete();
            $t->unsignedBigInteger('total')->default(0);
        });
        foreach (['settlement', 'refund'] as $dokumen) {
            Schema::create($dokumen.'_lines', function (Blueprint $t) use ($dokumen) {
                $t->id();
                $t->foreignId($dokumen.'_id')->constrained()->cascadeOnDelete();
                $t->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
                $t->foreignId('trade_return_id')->nullable()->constrained()->restrictOnDelete();
                $t->unsignedBigInteger('amount');
            });
        }
    }

    private function kepala(Blueprint $t): void
    {
        $t->string('kind', 10)->index();
        $t->foreignId('contact_id')->constrained()->restrictOnDelete();
    }

    private function nilai(Blueprint $t): void
    {
        $t->string('discount', 20)->nullable(); // "10%" atau "5000"
        $t->unsignedBigInteger('subtotal')->default(0);
        $t->unsignedBigInteger('discount_amount')->default(0);
        $t->unsignedBigInteger('total')->default(0);
    }

    private function baris(Blueprint $t): void
    {
        $t->string('description', 300)->nullable();
        $t->string('unit', 20)->nullable();
        $t->decimal('factor', 18, 4)->default(1);
        $t->decimal('qty', 18, 4);
        $t->decimal('base_qty', 18, 4);
    }

    private function harga(Blueprint $t): void
    {
        $t->decimal('price', 19, 4);
        $t->string('discount', 20)->nullable();
        $t->unsignedBigInteger('amount')->default(0); // setelah diskon baris
        $t->unsignedBigInteger('net')->default(0); // setelah diskon dokumen
    }

    public function down(): void
    {
        foreach (['refund', 'settlement', 'payment', 'trade_return', 'invoice', 'shipment', 'order'] as $dokumen) {
            Schema::dropIfExists($dokumen.'_lines');
        }
        foreach (['refunds', 'settlements', 'payments', 'trade_returns', 'invoices', 'shipments', 'orders', 'contacts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
