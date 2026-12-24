<?php

namespace App\Models;

use App\Models\Concerns\DokumenDagang;
use App\Services\Persediaan;
use App\Services\Sisa;
use App\Support\BarisJurnal;
use App\Support\Kuantitas;
use App\Support\Nilai;
use App\Support\Sisi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** Barang dikirim ke pelanggan atau diterima dari pemasok, sebelum atau tanpa faktur. */
abstract class Shipment extends Model
{
    use DokumenDagang;

    protected $table = 'shipments';

    protected function casts(): array
    {
        return ['contact_id' => 'integer', 'warehouse_id' => 'integer', 'order_id' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(static::sisi() === Sisi::Jual ? SalesOrder::class : PurchaseOrder::class, 'order_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function kolomAsal(): array
    {
        return ['order_id', 'order_line_id'];
    }

    public function nilai(): int
    {
        return (int) $this->lines()->sum('value');
    }

    public function ringkas(): string
    {
        return ($this->lines_count ?? $this->lines()->count()).' barang';
    }

    public function asal(): Collection
    {
        return collect([$this->order])->filter();
    }

    public function pemakai(): Collection
    {
        [$faktur, $retur] = static::sisi() === Sisi::Jual ? [SalesInvoice::class, SalesReturn::class] : [PurchaseInvoice::class, PurchaseReturn::class];

        return $faktur::posted()->whereHas('lines', fn ($q) => $q->whereIn('shipment_line_id', $this->lines()->select('id')))->get()
            ->concat($retur::posted()->where('shipment_id', $this->id)->get());
    }

    /** @return Collection<int, array{0: int, 1: int}> id baris => [sisa jumlah, sisa nilai] */
    public function sisaBaris(): Collection
    {
        return Sisa::kiriman($this->lines);
    }

    public function periksa(): void
    {
        $order = $this->order()->with('lines')->first();
        $this->periksaAsal($order);
        if ($order?->closed_at) {
            $this->tolak("{$order->number} sudah ditutup.");
        }
        $sisa = $order ? Sisa::pesanan($order->lines) : collect();
        foreach ($this->lines()->with('item')->get() as $l) {
            if ($l->order_line_id && Kuantitas::int($l->qty) > ($sisa[$l->order_line_id] ?? 0)) {
                $this->tolak("{$l->item->name}: sisa pesanan ".Kuantitas::teks(max(0, $sisa[$l->order_line_id] ?? 0))." {$l->unit}, tetapi ditulis ".jumlah($l->qty).'.');
            }
            if ($this->sisi() === Sisi::Beli && ! $l->order_line_id && $l->price === null) {
                $this->tolak("Isi perkiraan harga {$l->item->name}, karena penerimaan ini tanpa pesanan.");
            }
        }
    }

    public function gerakkan(Persediaan $stok): array
    {
        $jurnal = new BarisJurnal;
        $jual = static::sisi() === Sisi::Jual;
        foreach ($this->lines()->get() as $l) {
            $barang = Item::with('category')->findOrFail($l->item_id);
            $qty = Kuantitas::int($l->base_qty);
            if ($jual) {
                $nilai = $stok->keluar($barang, $this->warehouse_id, $qty, $this);
                $jurnal->debit('delivered', $nilai)->credit($barang->category->inventory_account_id, $nilai);
            } else {
                $nilai = $this->nilaiTerima($l);
                $stok->masuk($barang, $this->warehouse_id, $qty, $nilai, $this);
                $jurnal->debit($barang->category->inventory_account_id, $nilai)->credit('received', $nilai);
            }
            $l->update(['value' => $nilai]);
        }

        return $jurnal->semua($this->project_id);
    }

    /** Harga bersih pesanan sebanding jumlahnya, atau perkiraan harga. */
    private function nilaiTerima(ShipmentLine $l): int
    {
        if (! $l->order_line_id) {
            return (int) Kuantitas::harga($l->qty, $l->price);
        }
        $asal = OrderLine::findOrFail($l->order_line_id);

        return Nilai::sebagian($asal->net, Kuantitas::int($l->qty), Kuantitas::int($asal->qty), Sisa::pesanan(collect([$asal]))[$asal->id], Sisa::nilaiPesanan($asal));
    }
}
