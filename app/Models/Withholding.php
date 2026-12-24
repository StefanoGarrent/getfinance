<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use App\Support\Kuantitas;
use App\Support\Sisi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Jenis PPh yang dipotong saat pembayaran, misalnya PPh 23 jasa 2%. */
class Withholding extends Model
{
    use Tercatat;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'prepaid_account_id' => 'integer', 'payable_account_id' => 'integer'];
    }

    /** Pelanggan memotong: pajak dibayar di muka. Kita memotong pemasok: utang pajak. */
    public function akun(Sisi $sisi): int
    {
        return $sisi->jual() ? $this->prepaid_account_id : $this->payable_account_id;
    }

    /** Dasar pajak dari jumlah yang dipotong, untuk rekap. */
    public function dasar(int $potongan): int
    {
        return Kuantitas::bagian($potongan, 100_000, (int) bcmul((string) $this->rate, '1000', 0));
    }

    public function isUsed(): bool
    {
        return DB::table('payments')->where('withholding_id', $this->id)->exists();
    }
}
