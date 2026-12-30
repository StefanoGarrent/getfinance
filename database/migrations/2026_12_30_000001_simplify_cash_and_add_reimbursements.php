<?php

use App\Support\BawaanKas;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nama keperluan sehari-hari, misalnya "Bensin dan parkir", yang sudah tahu akun pembukuannya.
        Schema::create('cash_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('direction', 3);
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['direction', 'name']);
        });
        Schema::table('cash_entry_lines', fn (Blueprint $table) => $table->foreignId('cash_category_id')->nullable()->constrained()->restrictOnDelete());

        Schema::create('reimbursements', function (Blueprint $table) {
            $table->id();
            $table->string('number', 50)->nullable()->unique();
            $table->date('date')->index();
            $table->string('status', 10)->default('draft')->index();
            $table->string('memo', 500)->nullable();
            $table->string('party', 200); // yang menalangi
            $table->unsignedBigInteger('total')->default(0);
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('source_app', 30)->nullable();
            $table->string('source_ref', 100)->nullable();
            $table->unique(['source_app', 'source_ref'], 'reimbursements_asal_unik');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->date('reversal_date')->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->foreignId('copied_from_id')->nullable()->constrained('reimbursements')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('reimbursement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reimbursement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_category_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('memo', 300)->nullable();
        });
        Schema::table('cash_entries', fn (Blueprint $table) => $table->foreignId('reimbursement_id')->nullable()->constrained()->restrictOnDelete());

        BawaanKas::pasang();
    }

    public function down(): void
    {
        Schema::table('cash_entries', fn (Blueprint $table) => $table->dropConstrainedForeignId('reimbursement_id'));
        Schema::dropIfExists('reimbursement_lines');
        Schema::dropIfExists('reimbursements');
        Schema::table('cash_entry_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('cash_category_id'));
        Schema::dropIfExists('cash_categories');
    }
};
