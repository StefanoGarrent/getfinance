<?php

namespace App\Models;

use App\Models\Concerns\Dokumen;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/** Saldo awal akun. Selisihnya masuk ke Ekuitas saldo awal. */
class OpeningEntry extends Model
{
    use Dokumen;

    public static function jenis(): Jenis
    {
        return Jenis::SaldoAwal;
    }

    public function awalan(): string
    {
        return 'SA';
    }

    public function adalahSaldoAwal(): bool
    {
        return true;
    }

    public function lines(): HasMany
    {
        return $this->hasMany(OpeningEntryLine::class)->orderBy('id');
    }

    public function periksa(): void
    {
        $mulai = Setting::startDate();

        $pesan = match (true) {
            ! $this->date->equalTo($mulai->subDay()) => 'Tanggal mulai pembukuan sudah berubah. Simpan ulang draf ini dulu.',
            static::posted()->whereKeyNot($this->id)->exists() => 'Sudah ada saldo awal yang berlaku. Batalkan dulu yang lama.',
            $mulai->format('m-d') === '01-01' && $this->lines()->with('account')->get()->contains(fn ($l) => $l->account->isProfitLoss()) => 'Pembukuan mulai 1 Januari, jadi akun pendapatan dan beban harus kosong.',
            default => null,
        };
        if ($pesan) {
            throw ValidationException::withMessages(['lines' => $pesan]);
        }
    }

    public function barisJurnal(): array
    {
        $baris = $this->lines()->get()->map(fn ($l) => $l->only('account_id', 'debit', 'credit'))->all();
        $selisih = array_sum(array_column($baris, 'debit')) - array_sum(array_column($baris, 'credit'));
        if ($selisih !== 0) {
            $baris[] = ['account_id' => Account::system('opening_equity')->id, $selisih > 0 ? 'credit' : 'debit' => abs($selisih)];
        }

        return $baris;
    }

    public function nilai(): int
    {
        return (int) max($this->attributes['lines_sum_debit'] ?? $this->lines()->sum('debit'), $this->attributes['lines_sum_credit'] ?? $this->lines()->sum('credit'));
    }
}
