<?php

namespace App\Services;

use App\Models\Jenis;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/** Memastikan semua angka saling cocok. Dijalankan setiap malam dan di akhir tes. */
class Pemeriksaan
{
    /** @return array<int, string> daftar ketidakcocokan; kosong berarti semuanya cocok */
    public function jalankan(): array
    {
        $masalah = DB::table('journals as j')->leftJoin('journal_lines as l', 'l.journal_id', '=', 'j.id')->groupBy('j.id', 'j.number')
            ->havingRaw('COALESCE(SUM(l.debit), 0) <> COALESCE(SUM(l.credit), 0) OR COUNT(l.id) < 2')
            ->selectRaw('j.number, COALESCE(SUM(l.debit), 0) as d, COALESCE(SUM(l.credit), 0) as k')->get()
            ->map(fn ($r) => "Jurnal {$r->number} tidak seimbang: debit ".rupiah((int) $r->d).', kredit '.rupiah((int) $r->k).'.')->all();

        foreach (Jenis::cases() as $jenis) {
            $tabel = (new ($jenis->model()))->getTable();
            $jumlah = DB::table("$tabel as d")
                ->leftJoin('journals as j', fn ($q) => $q->on('j.source_id', '=', 'd.id')->where('j.source_type', $jenis->value))
                ->groupBy('d.id', 'd.number', 'd.status')
                ->selectRaw('d.id, d.number, d.status, COUNT(CASE WHEN j.id IS NOT NULL AND j.reverses_id IS NULL THEN 1 END) as asal, COUNT(j.reverses_id) as balik')->get();
            foreach ($jumlah as $r) {
                $harus = ['draft' => [0, 0], 'posted' => [1, 0], 'void' => [1, 1]][$r->status];
                if ([(int) $r->asal, (int) $r->balik] !== $harus) {
                    $masalah[] = "{$jenis->nama()} ".($r->number ?? "draf #{$r->id}").' tidak punya jurnal yang sesuai statusnya.';
                }
            }
        }

        return $masalah;
    }

    /** Jalankan dan simpan hasilnya untuk dashboard. @return array<int, string> */
    public function simpan(): array
    {
        $masalah = $this->jalankan();
        Setting::put('pemeriksaan', json_encode(['waktu' => now()->toDateTimeString(), 'masalah' => array_slice($masalah, 0, 50)]));

        return $masalah;
    }

    /** @return array{waktu: string, masalah: array<int, string>}|null */
    public static function terakhir(): ?array
    {
        return json_decode(Setting::find('pemeriksaan')?->value ?? 'null', true);
    }
}
