<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLine extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['item_id' => 'integer', 'account_id' => 'integer', 'order_line_id' => 'integer', 'shipment_line_id' => 'integer', 'amount' => 'integer', 'net' => 'integer', 'tax' => 'integer', 'tax_id' => 'integer', 'cost' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** Tarif pajaknya. Kolom `tax` berisi nilainya. */
    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(Tax::class, 'tax_id');
    }
}
