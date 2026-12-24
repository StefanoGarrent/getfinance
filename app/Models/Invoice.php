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

abstract class Invoice extends Model
{
    use DokumenDagang;

    protected $table = 'invoices';

    protected function casts(): array
    {
        return ['due_date' => 'immutable_date', 'is_opening' => 'boolean', 'subtotal' => 'integer', 'discount_amount' => 'integer', 'tax_total' => 'integer', 'price_includes_tax' => 'boolean', 'total' => 'integer', 'contact_id' => 'integer', 'warehouse_id' => 'integer', 'order_id' => 'integer'];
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
        return ['order_id', 'order_line_id', 'shipment_line_id'];
    }

    public function adalahSaldoAwal(): bool
    {
        return (bool) $this->is_opening;
    }

    /** Pengiriman atau penerimaan yang difakturkan. */
    public function shipments(): Collection
    {
        $kelas = static::sisi() === Sisi::Jual ? Delivery::class : Receipt::class;

        return $kelas::whereIn('id', ShipmentLine::whereIn('id', $this->lines()->whereNotNull('shipment_line_id')->select('shipment_line_id'))->select('shipment_id'))->get();
    }

    public function asal(): Collection
    {
        return collect([$this->order])->filter()->concat($this->shipments());
    }

    public function pemakai(): Collection
    {
        [$bayar, $saldo, $retur] = static::sisi() === Sisi::Jual ? [CustomerPayment::class, CustomerSettlement::class, SalesReturn::class] : [SupplierPayment::class, SupplierSettlement::class, PurchaseReturn::class];

        return $bayar::posted()->whereHas('lines', fn ($q) => $q->where('invoice_id', $this->id))->get()
            ->concat($saldo::posted()->where('invoice_id', $this->id)->get())->concat($retur::posted()->where('invoice_id', $this->id)->get());
    }

    /** Lunas, Sebagian, Belum dibayar, atau Jatuh tempo. */
    public function keadaan(int $sisa): ?string
    {
        return match (true) {
            ! $this->isPosted() => null,
            $sisa <= 0 => 'Lunas',
            $this->due_date->lt(today()) => 'Jatuh tempo',
            $sisa < $this->total => 'Sebagian',
            default => 'Belum dibayar',
        };
    }

    public function periksa(): void
    {
        if ($this->is_opening) {
            $sehariSebelum = Setting::startDate()->subDay();
            if (! $this->date->equalTo($sehariSebelum)) {
                $this->tolak('Tanggal mulai pembukuan sudah berubah. Simpan ulang draf ini dulu.');
            }

            return;
        }

        $this->periksaAsal($this->order_id ? $this->order()->first() : null);
        foreach ($this->shipments() as $kiriman) {
            $this->periksaAsal($kiriman);
        }
        $lines = $this->lines()->with('item')->get();
        $pesanan = Sisa::pesanan(OrderLine::whereIn('id', $lines->pluck('order_line_id')->filter())->get());
        $kiriman = Sisa::kiriman(ShipmentLine::whereIn('id', $lines->pluck('shipment_line_id')->filter())->get());
        foreach ($lines as $l) {
            $sisa = $l->shipment_line_id ? $kiriman[$l->shipment_line_id][0] : ($l->order_line_id ? $pesanan[$l->order_line_id] : null);
            if ($sisa !== null && Kuantitas::int($l->qty) > $sisa) {
                $this->tolak("{$l->item->name}: yang bisa difakturkan ".Kuantitas::teks(max(0, $sisa))." {$l->unit}, tetapi ditulis ".jumlah($l->qty).'.');
            }
            if ($l->item?->isGoods() && ! $l->shipment_line_id && ! $this->warehouse_id) {
                $this->tolak('Pilih gudang, karena ada barang yang langsung keluar atau masuk lewat faktur ini.', 'warehouse_id');
            }
        }
    }

    public function gerakkan(Persediaan $stok): array
    {
        $jurnal = new BarisJurnal;
        $jual = static::sisi() === Sisi::Jual;
        $jual ? $jurnal->debit('receivable', $this->total)->credit('vat_out', $this->tax_total) : $jurnal->credit('payable', $this->total)->debit('vat_in', $this->tax_total);

        foreach ($this->lines()->get() as $l) {
            $barang = $l->item_id ? Item::with('category')->findOrFail($l->item_id) : null;
            $biaya = $jual ? $this->barisJual($l, $barang, $stok, $jurnal) : $this->barisBeli($l, $barang, $stok, $jurnal);
            $l->update(['cost' => $biaya]);
        }

        return $jurnal->semua($this->project_id);
    }

    /** @return int HPP */
    private function barisJual(InvoiceLine $l, ?Item $barang, Persediaan $stok, BarisJurnal $jurnal): int
    {
        $jurnal->credit($barang ? $barang->category->sales_account_id : $l->account_id, $l->net);
        if (! $barang?->isGoods()) {
            return 0;
        }
        if ($l->shipment_line_id) {
            $hpp = $this->nilaiKiriman($l);
            $jurnal->credit('delivered', $hpp);
        } else {
            $hpp = $stok->keluar($barang, $this->warehouse_id, Kuantitas::int($l->base_qty), $this);
            $jurnal->credit($barang->category->inventory_account_id, $hpp);
        }
        $jurnal->debit($barang->category->cogs_account_id, $hpp);

        return $hpp;
    }

    /** @return int nilai penerimaan yang dilunasi, atau nilai barang yang masuk */
    private function barisBeli(InvoiceLine $l, ?Item $barang, Persediaan $stok, BarisJurnal $jurnal): int
    {
        if (! $barang?->isGoods()) {
            $jurnal->debit($barang ? $barang->category->cogs_account_id : $l->account_id, $l->net);

            return 0;
        }
        $persediaan = $barang->category->inventory_account_id;
        $qty = Kuantitas::int($l->base_qty);
        if (! $l->shipment_line_id) {
            $stok->masuk($barang, $this->warehouse_id, $qty, $l->net, $this);
            $jurnal->debit($persediaan, $l->net);

            return $l->net;
        }

        $nilai = $this->nilaiKiriman($l);
        $selisih = $l->net - $nilai;
        $keStok = $selisih === 0 ? 0 : $stok->ubahNilai($barang, ShipmentLine::findOrFail($l->shipment_line_id)->shipment()->value('warehouse_id'), $qty, $selisih, $this);
        $jurnal->debit('received', $nilai)->debit($persediaan, $keStok)->debit('purchase_variance', $selisih - $keStok);

        return $nilai;
    }

    private function nilaiKiriman(InvoiceLine $l): int
    {
        $asal = ShipmentLine::findOrFail($l->shipment_line_id);
        [$sisaQty, $sisaNilai] = Sisa::kiriman(collect([$asal]))[$asal->id];

        return Nilai::sebagian($asal->value, Kuantitas::int($l->qty), Kuantitas::int($asal->qty), $sisaQty, $sisaNilai);
    }
}
