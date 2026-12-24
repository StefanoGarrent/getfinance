<?php

namespace App\Models;

use App\Models\Concerns\DokumenDagang;
use App\Models\Concerns\MemakaiSaldo;
use App\Services\Sisa;
use App\Support\BarisJurnal;
use App\Support\Sisi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** Uang muka atau saldo kredit dipakai untuk melunasi satu faktur. */
abstract class Settlement extends Model
{
    use DokumenDagang, MemakaiSaldo {
        MemakaiSaldo::pemakai insteadof DokumenDagang;
    }

    protected $table = 'settlements';

    protected function casts(): array
    {
        return ['total' => 'integer', 'contact_id' => 'integer', 'invoice_id' => 'integer'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(static::sisi() === Sisi::Jual ? SalesInvoice::class : PurchaseInvoice::class, 'invoice_id');
    }

    public function asal(): Collection
    {
        return collect([$this->invoice])->concat($this->sumber());
    }

    public function periksa(): void
    {
        $faktur = $this->invoice()->firstOrFail();
        $this->periksaAsal($faktur);
        $this->periksaSaldo();
        $sisa = Sisa::satuFaktur($faktur);
        if ($this->total > $sisa) {
            $this->tolak("Sisa {$faktur->number} tinggal ".rupiah($sisa).'.');
        }
    }

    /** Saldo kredit retur sudah berada di akun piutang atau utang, jadi hanya uang muka yang dijurnal. */
    public function barisJurnal(): array
    {
        $uangMuka = (int) $this->lines()->whereNotNull('payment_id')->sum('amount');
        $pajak = $this->pajakUangMuka();
        $jurnal = new BarisJurnal;
        static::sisi() === Sisi::Jual
            ? $jurnal->debit('customer_deposit', $uangMuka - $pajak)->debit('vat_out', $pajak)->credit('receivable', $uangMuka)
            : $jurnal->debit('payable', $uangMuka)->credit('supplier_deposit', $uangMuka - $pajak)->credit('vat_in', $pajak);

        return $jurnal->semua($this->project_id);
    }
}
