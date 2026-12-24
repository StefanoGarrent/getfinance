<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\Jenis;
use App\Models\Setting;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Kosongkan transaksi percobaan sekali saja, sebelum pembukuan resmi. Pengguna, akun, kontak, dan barang dipertahankan. */
class MulaiResmi
{
    public function __construct(private Pembukuan $buku) {}

    public static function sudah(): bool
    {
        return Setting::find('resmi_sejak') !== null;
    }

    public function jalankan(): void
    {
        if (Artisan::call('app:backup') !== 0) {
            throw ValidationException::withMessages(['confirm' => 'Backup gagal, jadi tidak ada yang dihapus. Hubungi pengelola aplikasi.']);
        }

        $berkas = DB::transaction(function () {
            $this->buku->kunci();
            if (self::sudah()) {
                throw ValidationException::withMessages(['confirm' => 'Pembukuan resmi sudah dimulai.']);
            }
            $berkas = Attachment::pluck('path')->all();

            Schema::disableForeignKeyConstraints();
            try {
                foreach (['attachments', 'bank_statement_lines', 'bank_match_lines', 'bank_matches', 'bank_reconciliations', 'journal_lines', 'journals', 'stock_moves', 'stock_levels', 'number_sequences', 'periods'] as $tabel) {
                    DB::table($tabel)->delete();
                }
                foreach (Jenis::cases() as $jenis) {
                    $tabel = (new ($jenis->model()))->getTable();
                    if (Schema::hasTable($baris = str($tabel)->singular().'_lines')) {
                        DB::table($baris)->delete();
                    }
                    DB::table($tabel)->delete();
                }
            } finally {
                Schema::enableForeignKeyConstraints();
            }
            DB::table('items')->update(['qty' => 0, 'value' => 0]);
            Setting::put('resmi_sejak', now()->toDateTimeString());
            Setting::whereKey('pemeriksaan')->delete();
            ActivityLog::tulis('dimulai resmi', new Setting(['key' => 'pembukuan']));

            return $berkas;
        });
        Storage::disk('local')->delete($berkas);
    }
}
