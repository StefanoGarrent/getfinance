<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Anggaran satu akun untuk satu bulan, misalnya "2026-03". */
class Budget extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'account_id' => 'integer'];
    }
}
