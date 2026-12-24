<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satuan tambahan, misalnya dus berisi 12 satuan dasar. */
class ItemUnit extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];
}
