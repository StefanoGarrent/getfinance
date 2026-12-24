<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

abstract class Controller
{
    /** Ambil teks dari alamat. Nilai yang tidak masuk akal menjadi kosong. */
    protected function teks(Request $request, string $kunci): string
    {
        $nilai = $request->query($kunci);

        return is_string($nilai) ? mb_substr(trim($nilai), 0, 100) : '';
    }

    protected function tanggal(Request $request, string $kunci): ?CarbonImmutable
    {
        $nilai = $this->teks($request, $kunci);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) && CarbonImmutable::canBeCreatedFromFormat($nilai, 'Y-m-d')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $nilai) : null;
    }

    protected function aturanUang(int $minimal = 0): string
    {
        return "integer|min:{$minimal}|max:".config('akses.uang_maksimal');
    }
}
