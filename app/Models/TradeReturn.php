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

/** Retur atas faktur, atau atas barang yang belum difakturkan. */
abstract class TradeReturn extends Model
{
    use DokumenDagang;

    protected $table = 'trade_returns';

    protected function casts(): array
    {
        return ['contact_id' => 'integer', 'warehouse_id' => 'integer', 'invoice_id' => 'integer', 'shipment_id' => 'integer', 'total' => 'integer', 'tax_total' => 'integer', 'applied' => 'integer', 'credit' => 'integer'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(static::sisi() === Sisi::Jual ? SalesInvoice::class : PurchaseInvoice::class, 'invoice_id');
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(static::sisi() === Sisi::Jual ? Delivery::class : Receipt::class, 'shipment_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function ringkas(): string
    {
        return $this->invoice_id ? angka($this->total) : $this->lines()->count().' barang';
    }

    public function asal(): Collection
    {
        return collect([$this->invoice, $this->shipment])->filter();
    }

    public function pemakai(): Collection
    {
        [$saldo, $kembali] = static::sisi() === Sisi::Jual ? [CustomerSettlement::class, CustomerRefund::class] : [SupplierSettlement::class, SupplierRefund::class];

        return collect([$saldo, $kembali])->flatMap(fn ($k) => $k::posted()->whereHas('lines', fn ($q) => $q->where('trade_return_id', $this->id))->get());
    }

    public function periksa(): void
    {
        $this->periksaAsal($this->asal()->first() ?? $this->tolak('Pilih faktur atau pengiriman yang diretur.'));
        $lines = $this->lines()->with('item')->get();
        $faktur = Sisa::barisFaktur(InvoiceLine::whereIn('id', $lines->pluck('invoice_line_id')->filter())->get());
        $kiriman = Sisa::kiriman(ShipmentLine::whereIn('id', $lines->pluck('shipment_line_id')->filter())->get());
        foreach ($lines as $l) {
            $sisa = $l->invoice_line_id ? $faktur[$l->invoice_line_id][0] : $kiriman[$l->shipment_line_id][0];
            if (Kuantitas::int($l->qty) > $sisa) {
                $this->tolak(($l->item?->name ?? $l->description).': yang bisa diretur '.Kuantitas::teks(max(0, $sisa))." {$l->unit}, tetapi ditulis ".jumlah($l->qty).'.');
            }
            if ($l->item?->isGoods() && ! $this->warehouse_id) {
                $this->tolak('Pilih gudang untuk barang yang diretur.', 'warehouse_id');
            }
        }
    }

    public function gerakkan(Persediaan $stok): array
    {
        $jurnal = new BarisJurnal;
        $total = $totalPajak = 0;
        foreach ($this->lines()->get() as $l) {
            [$bersih, $biaya, $pajak] = $this->nilaiBaris($l);
            $barang = $l->item_id ? Item::with('category')->findOrFail($l->item_id) : null;
            static::sisi() === Sisi::Jual ? $this->barisJual($l, $barang, $biaya, $stok, $jurnal) : $this->barisBeli($l, $barang, $bersih, $biaya, $stok, $jurnal);
            $l->update(['net' => $bersih, 'cost' => $biaya, 'tax' => $pajak]);
            $total += $bersih + $pajak;
            $totalPajak += $pajak;
        }

        if ($this->invoice_id) {
            static::sisi() === Sisi::Jual
                ? $jurnal->debit('sales_return', $total - $totalPajak)->debit('vat_out', $totalPajak)->credit('receivable', $total)
                : $jurnal->debit('payable', $total)->credit('vat_in', $totalPajak);
        }
        $dipakai = $this->invoice_id ? min($total, max(0, Sisa::satuFaktur($this->invoice()->firstOrFail()))) : 0;
        $this->forceFill(['total' => $total, 'tax_total' => $totalPajak, 'applied' => $dipakai, 'credit' => $total - $dipakai]);

        return $jurnal->semua($this->project_id);
    }

    /** @return array{0: int, 1: int, 2: int} nilai sebelum pajak, biaya, dan pajak bagian yang diretur */
    private function nilaiBaris(TradeReturnLine $l): array
    {
        $qty = Kuantitas::int($l->qty);
        if ($l->invoice_line_id) {
            $asal = InvoiceLine::findOrFail($l->invoice_line_id);
            [$sisaQty, $sisaBersih, $sisaBiaya, $sisaPajak] = Sisa::barisFaktur(collect([$asal]))[$asal->id];
            $semua = Kuantitas::int($asal->qty);

            return [Nilai::sebagian($asal->net, $qty, $semua, $sisaQty, $sisaBersih), Nilai::sebagian($asal->cost, $qty, $semua, $sisaQty, $sisaBiaya), Nilai::sebagian($asal->tax, $qty, $semua, $sisaQty, $sisaPajak)];
        }
        $asal = ShipmentLine::findOrFail($l->shipment_line_id);
        [$sisaQty, $sisaNilai] = Sisa::kiriman(collect([$asal]))[$asal->id];

        return [0, Nilai::sebagian($asal->value, $qty, Kuantitas::int($asal->qty), $sisaQty, $sisaNilai), 0];
    }

    private function barisJual(TradeReturnLine $l, ?Item $barang, int $biaya, Persediaan $stok, BarisJurnal $jurnal): void
    {
        if ($barang?->isGoods()) {
            $stok->masuk($barang, $this->warehouse_id, Kuantitas::int($l->base_qty), $biaya, $this);
            $jurnal->debit($barang->category->inventory_account_id, $biaya)->credit($l->invoice_line_id ? $barang->category->cogs_account_id : 'delivered', $biaya);
        }
    }

    /** Barang keluar dengan HPP sekarang; bedanya dengan nilai retur masuk ke selisih harga pembelian. */
    private function barisBeli(TradeReturnLine $l, ?Item $barang, int $bersih, int $biaya, Persediaan $stok, BarisJurnal $jurnal): void
    {
        if (! $barang?->isGoods()) {
            $jurnal->credit($barang ? $barang->category->cogs_account_id : InvoiceLine::findOrFail($l->invoice_line_id)->account_id, $bersih);

            return;
        }
        $hpp = $stok->keluar($barang, $this->warehouse_id, Kuantitas::int($l->base_qty), $this);
        $nilai = $l->invoice_line_id ? $bersih : $biaya;
        if (! $l->invoice_line_id) {
            $jurnal->debit('received', $biaya);
        }
        $jurnal->credit($barang->category->inventory_account_id, $hpp)->credit('purchase_variance', $nilai - $hpp);
    }
}
