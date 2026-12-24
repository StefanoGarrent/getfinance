<?php

namespace App\Models\Concerns;

use App\Models\Item;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BarisBarang
{
    public function initializeBarisBarang(): void
    {
        $this->timestamps = false;
        $this->guard(['id']);
        $this->mergeCasts(['item_id' => 'integer', 'value' => 'integer']);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
