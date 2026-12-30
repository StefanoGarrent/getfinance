<?php

namespace App\Models;

use App\Models\Concerns\Dokumen;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/** Uang masuk atau keluar di luar faktur. */
class CashEntry extends Model
{
    use Dokumen;

    protected function casts(): array
    {
        return ['total' => 'integer', 'cash_account_id' => 'integer', 'reimbursement_id' => 'integer'];
    }

    public static function jenis(): Jenis
    {
        return Jenis::Kas;
    }

    public function masuk(): bool
    {
        return $this->direction === 'in';
    }

    public function awalan(): string
    {
        return $this->masuk() ? 'KM' : 'KK';
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'cash_account_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CashEntryLine::class)->orderBy('id');
    }

    public function reimbursement(): BelongsTo
    {
        return $this->belongsTo(Reimbursement::class);
    }

    /** Utang reimburse hanya dilunasi oleh kas keluar untuk reimburse itu, satu kali dan penuh. */
    public function periksa(): void
    {
        $utang = $this->lines()->where('account_id', Account::where('system_key', 'reimburse')->value('id'))->sum('amount');
        if ($this->reimbursement_id === null && ! $utang) {
            return;
        }
        $r = $this->reimbursement()->first();
        $pesan = match (true) {
            $r === null => 'Bayar reimburse dari halaman reimburse-nya.',
            ! $r->isPosted() => "{$r->namaLog()} belum berlaku atau sudah batal.",
            $r->payments()->exists() => "{$r->number} sudah diganti.",
            $this->masuk() || (int) $utang !== $r->total || $this->total !== $r->total => 'Jumlahnya tidak sama dengan reimburse-nya.',
            $this->date->lt($r->date) => 'Tanggal tidak boleh lebih awal dari '.$r->number.' ('.$r->date->format('d/m/Y').').',
            default => null,
        };
        if ($pesan) {
            throw ValidationException::withMessages(['date' => $pesan]);
        }
    }

    public function barisJurnal(): array
    {
        [$kas, $lawan] = $this->masuk() ? ['debit', 'credit'] : ['credit', 'debit'];
        $baris = $this->lines()->get();

        $barisKas = [['account_id' => $this->cash_account_id, $kas => $baris->sum('amount'), 'memo' => $this->party, 'project_id' => $this->project_id]];
        $barisLawan = $baris->map(fn ($l) => ['account_id' => $l->account_id, $lawan => $l->amount, 'memo' => $l->memo, 'project_id' => $this->project_id])->all();

        return $this->masuk() ? [...$barisKas, ...$barisLawan] : [...$barisLawan, ...$barisKas]; // debit dulu
    }

    public function nilai(): int
    {
        return $this->total;
    }
}
