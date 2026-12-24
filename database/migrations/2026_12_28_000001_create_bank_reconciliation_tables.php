<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->bigInteger('ending_balance');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('finished_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['account_id', 'date']);
        });
        // Satu kelompok yang jumlahnya sama: beberapa baris buku, dan bila ada berkasnya, beberapa mutasi bank.
        Schema::create('bank_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_reconciliation_id')->constrained()->cascadeOnDelete();
        });
        Schema::create('bank_match_lines', function (Blueprint $table) {
            $table->foreignId('journal_line_id')->primary()->constrained()->restrictOnDelete();
            $table->foreignId('bank_match_id')->constrained()->cascadeOnDelete();
        });
        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_reconciliation_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('description', 500)->nullable();
            $table->bigInteger('amount'); // masuk positif, keluar negatif
            $table->foreignId('bank_match_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['bank_statement_lines', 'bank_match_lines', 'bank_matches', 'bank_reconciliations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
