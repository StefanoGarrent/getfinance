<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Tingkat harga, misalnya Grosir. Hanya mengisi harga awal di formulir penjualan. */
class PriceLevel extends Model
{
    use Tercatat;

    protected $guarded = ['id'];

    /** @return Collection<int, string> id barang => harga per satuan dasar */
    public function harga(): Collection
    {
        return DB::table('item_prices')->where('price_level_id', $this->id)->pluck('price', 'item_id');
    }

    public function isUsed(): bool
    {
        return Contact::where('price_level_id', $this->id)->exists();
    }

    /** Harga jual satuan dasar untuk satu pelanggan. */
    public static function untuk(?Contact $kontak, Item $barang): string
    {
        return ($kontak?->price_level_id ? DB::table('item_prices')->where('price_level_id', $kontak->price_level_id)->where('item_id', $barang->id)->value('price') : null) ?? $barang->sell_price;
    }
}
