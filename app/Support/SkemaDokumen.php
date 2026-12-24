<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kolom yang dimiliki semua dokumen, dipakai migrasi sejak tahap 3. */
final class SkemaDokumen
{
    public static function buat(string $name, Closure $extra): void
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
}
