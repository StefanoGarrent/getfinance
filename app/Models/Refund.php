<?php

namespace App\Models;

use App\Models\Concerns\DokumenDagang;
use App\Models\Concerns\MemakaiSaldo;
use App\Support\BarisJurnal;
use App\Support\Sisi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** Uang muka atau saldo kredit dikembalikan sebagai uang. */
abstract class Refund extends Model
{
    use DokumenDagang, MemakaiSaldo {
        MemakaiSaldo::pemakai insteadof DokumenDagang;
    }

    protected $table = 'refunds';

    protected function casts(): array
    {
        return ['total' => 'integer', 'contact_id' => 'integer', 'cash_account_id' => 'integer'];
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'cash_account_id');
    }

    public function asal(): Collection
    {
        return $this->sumber();
    }

    public function periksa(): void
    {
        $this->periksaSaldo();
    }

    public function barisJurnal(): array
    {
        $uangMuka = (int) $this->lines()->whereNotNull('payment_id')->sum('amount');
        $pajak = $this->pajakUangMuka();
        [$lawan, $kas] = static::sisi() === Sisi::Jual ? ['debit', 'credit'] : ['credit', 'debit'];

        return (new BarisJurnal)->$lawan(static::sisi()->uangMuka(), $uangMuka - $pajak)->$lawan(static::sisi()->ppn(), $pajak)->$lawan(static::sisi()->tagihan(), $this->total - $uangMuka)
            ->$kas($this->cash_account_id, $this->total)->semua($this->project_id);
    }
}
