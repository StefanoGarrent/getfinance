<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->primary(['user_id', 'role']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 50)->primary();
            $table->text('value')->nullable();
        });
        DB::table('settings')->insert(['key' => 'buku', 'value' => null]);

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->string('action', 30);
            $table->string('subject_type', 50);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label');
            $table->json('changes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->index();
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->string('group', 20)->index();
            $table->foreignId('parent_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->boolean('is_postable')->default(true);
            $table->boolean('is_active')->default(true);
            $table->string('control', 30)->nullable();
            $table->string('system_key', 30)->nullable()->unique();
            $table->string('bank_name', 100)->nullable();
            $table->string('bank_number', 50)->nullable();
            $table->string('bank_holder', 150)->nullable();
            $table->timestamps();
        });

        // Tempat untuk sambungan aplikasi lain (tahap 5).
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100)->unique();
            $table->string('name', 200);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('periods', function (Blueprint $table) {
            $table->id();
            $table->char('month', 7)->unique();
            $table->foreignId('closed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at');
        });

        Schema::create('number_sequences', function (Blueprint $table) {
            $table->string('type', 10);
            $table->char('period', 7);
            $table->unsignedInteger('last')->default(0);
            $table->primary(['type', 'period']);
        });

        Schema::create('journals', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->date('date')->index();
            $table->string('memo', 500)->nullable();
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('journals')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('debit')->default(0);
            $table->unsignedBigInteger('credit')->default(0);
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('memo', 300)->nullable();
            $table->index(['account_id', 'journal_id']);
        });
        DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT journal_lines_satu_sisi CHECK ((debit > 0 AND credit = 0) OR (credit > 0 AND debit = 0))');

        $this->document('manual_journals');
        Schema::create('manual_journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manual_journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('debit')->default(0);
            $table->unsignedBigInteger('credit')->default(0);
            $table->string('memo', 300)->nullable();
        });

        $this->document('cash_entries', function (Blueprint $table) {
            $table->string('direction', 3);
            $table->foreignId('cash_account_id')->constrained('accounts')->restrictOnDelete();
            $table->string('party', 200)->nullable();
            $table->unsignedBigInteger('total')->default(0);
        });
        Schema::create('cash_entry_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('memo', 300)->nullable();
        });

        $this->document('cash_transfers', function (Blueprint $table) {
            $table->foreignId('from_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('to_id')->constrained('accounts')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('fee')->default(0);
            $table->foreignId('fee_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
        });

        $this->document('opening_entries');
        Schema::create('opening_entry_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opening_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('debit')->default(0);
            $table->unsignedBigInteger('credit')->default(0);
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 40);
            $table->unsignedBigInteger('document_id');
            $table->string('path');
            $table->string('name');
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->index(['document_type', 'document_id']);
        });
    }

    /** Kolom yang dimiliki semua dokumen. */
    private function document(string $name, ?Closure $extra = null): void
    {
        Schema::create($name, function (Blueprint $table) use ($name, $extra) {
            $table->id();
            $table->string('number', 50)->nullable()->unique();
            $table->date('date')->index();
            $table->string('status', 10)->default('draft')->index();
            $table->string('memo', 500)->nullable();
            if ($extra) {
                $extra($table);
            }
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
        foreach (['attachments', 'opening_entry_lines', 'opening_entries', 'cash_transfers', 'cash_entry_lines', 'cash_entries',
            'manual_journal_lines', 'manual_journals', 'journal_lines', 'journals', 'number_sequences', 'periods', 'projects',
            'accounts', 'activity_logs', 'settings', 'role_user'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
