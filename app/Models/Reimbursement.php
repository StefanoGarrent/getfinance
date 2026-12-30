<?php

namespace App\Models;

use App\Models\Concerns\Dokumen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Pengeluaran kantor yang ditalangi seseorang. Menjadi utang sampai uangnya diganti lewat kas keluar. */
class Reimbursement extends Model
{
    use Dokumen;

    protected function casts(): array
    {
        return ['total' => 'integer'];
    }

    public static function jenis(): Jenis
    {
        return Jenis::Reimburse;
    }

    public function awalan(): string
    {
        return 'RB';
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ReimbursementLine::class)->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CashEntry::class)->where('status', 'posted');
    }

    /** Sudah berlaku tetapi uangnya belum diganti. */
    public function scopeUnpaid(Builder $query): void
    {
        $query->where('status', 'posted')->whereDoesntHave('payments');
    }

    public function keadaan(): ?string
    {
        return $this->isPosted() ? ($this->payments->isEmpty() ? 'Belum diganti' : 'Sudah diganti') : null;
    }

    public function periksa(): void {}

    public function barisJurnal(): array
    {
        $baris = $this->lines()->get();

        return [...$baris->map(fn ($l) => ['account_id' => $l->account_id, 'debit' => $l->amount, 'memo' => $l->memo, 'project_id' => $this->project_id])->all(),
            ['account_id' => Account::system('reimburse')->id, 'credit' => (int) $baris->sum('amount'), 'memo' => $this->party, 'project_id' => $this->project_id]];
    }

    public function penghalangBatal(): ?string
    {
        $bayar = $this->payments()->pluck('number');

        return $bayar->isEmpty() ? null : 'Uangnya sudah diganti lewat '.$bayar->join(', ').'. Batalkan itu dulu.';
    }

    public function nilai(): int
    {
        return $this->total;
    }
}
