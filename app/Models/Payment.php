<?php

namespace App\Models;

use App\Models\Concerns\DokumenDagang;
use App\Services\Sisa;
use App\Support\BarisJurnal;
use App\Support\Sisi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** Uang dari pelanggan atau ke pemasok, untuk beberapa faktur. Kelebihannya menjadi uang muka. */
abstract class Payment extends Model
{
    use DokumenDagang;

    protected $table = 'payments';

    protected function casts(): array
    {
        return ['is_opening' => 'boolean', 'amount' => 'integer', 'deposit' => 'integer', 'deposit_tax' => 'integer', 'deposit_tax_id' => 'integer', 'contact_id' => 'integer', 'cash_account_id' => 'integer', 'discount_account_id' => 'integer', 'withholding_id' => 'integer', 'withheld' => 'integer'];
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'cash_account_id');
    }

    public function discountAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'discount_account_id');
    }

    public function withholding(): BelongsTo
    {
        return $this->belongsTo(Withholding::class);
    }

    public function nilai(): int
    {
        return $this->amount;
    }

    public function adalahSaldoAwal(): bool
    {
        return (bool) $this->is_opening;
    }

    public function asal(): Collection
    {
        $kelas = static::sisi() === Sisi::Jual ? SalesInvoice::class : PurchaseInvoice::class;

        return $kelas::whereIn('id', $this->lines()->select('invoice_id'))->get();
    }

    public function pemakai(): Collection
    {
        [$saldo, $kembali] = static::sisi() === Sisi::Jual ? [CustomerSettlement::class, CustomerRefund::class] : [SupplierSettlement::class, SupplierRefund::class];

        return collect([$saldo, $kembali])->flatMap(fn ($k) => $k::posted()->whereHas('lines', fn ($q) => $q->where('payment_id', $this->id))->get());
    }

    public function periksa(): void
    {
        if ($this->is_opening && ! $this->date->equalTo(Setting::startDate()->subDay())) {
            $this->tolak('Tanggal mulai pembukuan sudah berubah. Simpan ulang draf ini dulu.');
        }
        $lines = $this->lines()->get();
        $faktur = $this->asal()->keyBy('id');
        $sisa = Sisa::faktur($faktur->keys()->all());
        foreach ($lines as $l) {
            $f = $faktur[$l->invoice_id] ?? $this->tolak('Ada faktur yang tidak ditemukan.');
            $this->periksaAsal($f);
            if ($l->amount + $l->discount + $l->withheld > $sisa[$f->id]) {
                $this->tolak("Sisa {$f->number} tinggal ".rupiah($sisa[$f->id]).'.');
            }
        }
        if ($lines->sum('amount') > $this->amount) {
            $this->tolak('Jumlah yang dibagikan ke faktur melebihi uangnya.', 'amount');
        }
        if ($lines->sum('withheld') > 0 && ! $this->withholding_id) {
            $this->tolak('Pilih jenis PPh yang dipotong.', 'withholding_id');
        }
        if ($lines->sum('discount') > 0 && ! $this->discount_account_id) {
            $this->tolak('Pilih akun untuk potongan.', 'discount_account_id');
        }
    }

    public function barisJurnal(): array
    {
        $lines = $this->lines()->get();
        $potongan = (int) $lines->sum('discount');
        $this->withheld = (int) $lines->sum('withheld');
        $this->deposit = $this->amount - (int) $lines->sum('amount');
        $this->deposit_tax = $this->deposit_tax_id && $this->deposit > 0 ? Tax::findOrFail($this->deposit_tax_id)->terkandung($this->deposit) : 0;
        $uang = $this->is_opening ? Account::system('opening_equity')->id : $this->cash_account_id;

        $jurnal = new BarisJurnal;
        [$masuk, $keluar] = static::sisi() === Sisi::Jual ? ['debit', 'credit'] : ['credit', 'debit'];
        $jurnal->$masuk($uang, $this->amount);
        if ($potongan > 0) {
            $jurnal->$masuk($this->discount_account_id, $potongan);
        }
        if ($this->withheld > 0) {
            $jurnal->$masuk($this->withholding()->firstOrFail()->akun(static::sisi()), $this->withheld);
        }
        $jurnal->$keluar(static::sisi()->tagihan(), (int) $lines->sum('amount') + $potongan + $this->withheld)->$keluar(static::sisi()->uangMuka(), $this->deposit - $this->deposit_tax)->$keluar(static::sisi()->ppn(), $this->deposit_tax);

        return $jurnal->semua($this->project_id);
    }
}
