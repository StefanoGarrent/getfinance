<?php

namespace App\Console\Commands;

use App\Services\AsetTetap;
use App\Services\Pemeriksaan;
use Illuminate\Console\Command;

class Periksa extends Command
{
    protected $signature = 'app:periksa';

    protected $description = 'Periksa apakah semua angka pembukuan saling cocok';

    /** Dijalankan cron setiap malam, jadi penyusutan otomatis ikut dicatat di sini sebelum diperiksa. */
    public function handle(Pemeriksaan $pemeriksaan, AsetTetap $aset): int
    {
        array_map($this->line(...), $aset->malam());
        $masalah = $pemeriksaan->simpan();
        array_map($this->error(...), $masalah);
        $this->info($masalah === [] ? 'Semua angka cocok.' : count($masalah).' masalah ditemukan.');

        return $masalah === [] ? self::SUCCESS : self::FAILURE;
    }
}
