<?php

namespace App\Support;

use App\Models\Setting;

/** Pengaturan PPN dari halaman Pajak. Selama mati, dokumen baru tidak berpajak; dokumen lama tidak berubah. */
final class Ppn
{
    public const PENGATURAN = ['ppn_aktif', 'ppn_bawaan', 'ppn_termasuk', 'ppn_uang_muka'];

    /** @return array{aktif: bool, bawaan: ?int, termasuk: bool, uang_muka: bool} */
    public static function pengaturan(): array
    {
        $isi = Setting::whereIn('key', self::PENGATURAN)->pluck('value', 'key');

        return ['aktif' => ($isi['ppn_aktif'] ?? '') === '1', 'bawaan' => ($isi['ppn_bawaan'] ?? null) ? (int) $isi['ppn_bawaan'] : null,
            'termasuk' => ($isi['ppn_termasuk'] ?? '') === '1', 'uang_muka' => ($isi['ppn_uang_muka'] ?? '') === '1'];
    }

    public static function aktif(): bool
    {
        return self::pengaturan()['aktif'];
    }
}
