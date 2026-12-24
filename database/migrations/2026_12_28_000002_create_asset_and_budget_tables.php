<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->document('assets', function (Blueprint $table) {
            $table->string('name', 200);
            $table->string('location', 150)->nullable();
            $table->date('acquired_on');
            $table->foreignId('asset_account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('accumulated_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignId('expense_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignId('offset_account_id')->nullable()->constrained('accounts')->restrictOnDelete(); // kosong: nilainya sudah ada di buku
            $table->unsignedBigInteger('cost');
            $table->unsignedBigInteger('salvage')->default(0);
            $table->unsignedBigInteger('opening_accumulated')->default(0);
            $table->unsignedSmallInteger('life_months')->default(0); // sejak starts_on; nol berarti tidak disusutkan
            $table->date('starts_on')->nullable();
        });
        $this->document('depreciations', fn (Blueprint $table) => $table->unsignedBigInteger('total')->default(0));
        Schema::create('depreciation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('depreciation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
        });
        $this->document('asset_disposals', function (Blueprint $table) {
            $table->foreignId('asset_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('proceeds')->default(0);
            $table->foreignId('cash_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignId('result_account_id')->constrained('accounts')->restrictOnDelete();
            $table->unsignedBigInteger('accumulated')->default(0);
        });
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->char('month', 7);
            $table->unsignedBigInteger('amount');
            $table->unique(['account_id', 'month']);
        });
    }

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

    public function down(): void
    {
        foreach (['budgets', 'asset_disposals', 'depreciation_lines', 'depreciations', 'assets'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
