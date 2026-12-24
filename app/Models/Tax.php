<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use App\Support\Kuantitas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Tarif pajak yang diatur pengguna. Setelah dipakai, angkanya tidak bisa diubah; buat tarif baru. */
class Tax extends Model
{
    use Tercatat;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['base_num' => 'integer', 'base_den' => 'integer', 'is_active' => 'boolean'];
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('id');
    }

    /** Pajak = nilai × atas ÷ bawah. Contoh 12% dari 11/12: 132.000 ÷ 1.200.000. */
    private function atas(): int
    {
        return $this->base_num * (int) bcmul((string) $this->rate, '1000', 0);
    }

    private function bawah(): int
    {
        return $this->base_den * 100_000;
    }

    /** Pajak atas nilai sebelum pajak. */
    public function dari(int $nilai): int
    {
        return Kuantitas::bagian($nilai, $this->atas(), $this->bawah());
    }

    /** Pajak yang terkandung di nilai yang sudah termasuk pajak. */
    public function terkandung(int $kotor): int
    {
        return Kuantitas::bagian($kotor, $this->atas(), $this->bawah() + $this->atas());
    }

    /** Dasar pengenaan pajak, misalnya 11/12 dari nilai jual. */
    public function dasar(int $nilai): int
    {
        return Kuantitas::bagian($nilai, $this->base_num, $this->base_den);
    }

    /** Untuk hitungan di layar. */
    public function pengali(): float
    {
        return $this->atas() / $this->bawah();
    }

    public function isUsed(): bool
    {
        foreach (['order_lines' => 'tax_id', 'invoice_lines' => 'tax_id', 'payments' => 'deposit_tax_id'] as $tabel => $kolom) {
            if (DB::table($tabel)->where($kolom, $this->id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
