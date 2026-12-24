<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RefundLine extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tax' => 'integer', 'payment_id' => 'integer', 'trade_return_id' => 'integer', 'amount' => 'integer'];
    }
}
