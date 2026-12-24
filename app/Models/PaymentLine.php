<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentLine extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['invoice_id' => 'integer', 'amount' => 'integer', 'discount' => 'integer', 'withheld' => 'integer'];
    }
}
