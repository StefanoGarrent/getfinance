<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu mutasi dari berkas bank. Uang masuk positif, keluar negatif. */
class BankStatementLine extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'immutable_date', 'amount' => 'integer', 'bank_match_id' => 'integer'];
    }
}
