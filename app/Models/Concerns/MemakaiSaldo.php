<?php

namespace App\Models\Concerns;

use App\Models\CustomerPayment;
use App\Models\PurchaseReturn;
use App\Models\SalesReturn;
use App\Models\SupplierPayment;
use App\Services\Sisa;
use App\Support\Sisi;
use Illuminate\Support\Collection;

/** Dokumen yang memakai uang muka atau saldo kredit retur. */
trait MemakaiSaldo
{
    public function pemakai(): Collection
    {
        return collect();
    }

    /** Pembayaran dan retur yang saldonya dipakai. */
    public function sumber(): Collection
    {
        [$bayar, $retur] = static::sisi() === Sisi::Jual ? [CustomerPayment::class, SalesReturn::class] : [SupplierPayment::class, PurchaseReturn::class];

        return $bayar::whereIn('id', $this->lines()->whereNotNull('payment_id')->select('payment_id'))->get()
            ->concat($retur::whereIn('id', $this->lines()->whereNotNull('trade_return_id')->select('trade_return_id'))->get());
    }

    protected function periksaSaldo(): void
    {
        foreach ($this->sumber() as $s) {
            $this->periksaAsal($s);
        }
        $saldo = Sisa::saldo(static::sisi(), $this->contact_id)->keyBy(fn ($s) => "{$s->jenis}-{$s->id}");
        foreach ($this->lines()->get() as $l) {
            $s = $saldo[$l->payment_id ? "payment-{$l->payment_id}" : "trade_return-{$l->trade_return_id}"] ?? null;
            if ($l->amount > ($s->sisa ?? 0)) {
                $this->tolak('Saldo '.($s->number ?? 'itu').' tinggal '.rupiah($s->sisa ?? 0).'.');
            }
        }
    }
}
