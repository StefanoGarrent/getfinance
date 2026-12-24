<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ShipmentLine extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['item_id' => 'integer', 'order_line_id' => 'integer', 'value' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(OrderLine::class);
    }

    /** Kepala dokumennya, tanpa membedakan jual atau beli. */
    public function shipment(): Builder
    {
        return DB::table('shipments')->where('id', $this->shipment_id);
    }
}
