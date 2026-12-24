<?php

namespace App\Models;

use App\Models\Concerns\DokumenDagang;
use App\Services\Sisa;
use App\Support\Kuantitas;
use App\Support\Sisi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** Penawaran dan pesanan. Tidak memengaruhi stok atau pembukuan. */
abstract class Order extends Model
{
    use DokumenDagang;

    protected $table = 'orders';

    protected function casts(): array
    {
        return ['due_date' => 'immutable_date', 'closed_at' => 'datetime', 'subtotal' => 'integer', 'discount_amount' => 'integer', 'tax_total' => 'integer', 'price_includes_tax' => 'boolean', 'total' => 'integer', 'contact_id' => 'integer'];
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(SalesQuote::class, 'quote_id');
    }

    public function kolomAsal(): array
    {
        return ['quote_id'];
    }

    public function asal(): Collection
    {
        return collect([$this->quote])->filter();
    }

    public function pemakai(): Collection
    {
        if (static::JENIS === Jenis::Penawaran) {
            return SalesOrder::posted()->where('quote_id', $this->id)->get();
        }
        [$kirim, $faktur] = static::sisi() === Sisi::Jual ? [Delivery::class, SalesInvoice::class] : [Receipt::class, PurchaseInvoice::class];

        return $kirim::posted()->where('order_id', $this->id)->get()->concat($faktur::posted()->where('order_id', $this->id)->get());
    }

    public function periksa(): void
    {
        $this->periksaAsal($this->quote_id ? SalesQuote::find($this->quote_id) : null);
    }

    public function barisJurnal(): array
    {
        return [];
    }

    /** @return Collection<int, int> id baris => sisa yang belum dikirim atau difakturkan */
    public function sisaBaris(): Collection
    {
        return Sisa::pesanan($this->lines);
    }

    /** Ada kiriman yang belum difakturkan, jasa yang tersisa, atau barang yang belum pernah dikirim. */
    public function bisaDifakturkan(): bool
    {
        $kiriman = ShipmentLine::whereIn('shipment_id', Jenis::dari(static::sisi(), 'kirim')->model()::posted()->where('order_id', $this->id)->select('id'))->get();
        if (Sisa::kiriman($kiriman)->contains(fn (array $s) => $s[0] > 0)) {
            return true;
        }
        $sisa = $this->sisaBaris();

        return ! $this->closed_at && $this->lines->contains(fn ($l) => $sisa[$l->id] > 0 && ($kiriman->isEmpty() || ! $l->item->isGoods()));
    }

    /** Terbuka, Sebagian, Selesai, atau Ditutup. Null untuk penawaran dan pesanan yang tidak berlaku. */
    public function keadaan(?Collection $sisa = null): ?string
    {
        if (! $this->isPosted() || static::JENIS === Jenis::Penawaran) {
            return null;
        }
        if ($this->closed_at) {
            return 'Ditutup';
        }
        $sisa ??= $this->sisaBaris();

        return match (true) {
            $this->lines->every(fn ($l) => $sisa[$l->id] <= 0) => 'Selesai',
            $this->lines->contains(fn ($l) => $sisa[$l->id] !== Kuantitas::int($l->qty)) => 'Sebagian',
            default => 'Terbuka',
        };
    }
}
