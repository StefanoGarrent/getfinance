<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Validation\ValidationException;

/**
 * Membaca berkas mutasi dari bank. Setiap bank punya susunan sendiri, jadi kolom dikenali dari judulnya:
 * tanggal, keterangan, lalu debit dan kredit terpisah, atau satu kolom jumlah dengan tanda DB/CR.
 */
class MutasiBank
{
    public const BARIS_MAKSIMAL = 5000;

    private const BULAN = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7, 'agu' => 8, 'ags' => 8, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'des' => 12, 'dec' => 12];

    public function __construct(private Xlsx $xlsx) {}

    /** @return array{baris: array<int, array{date: string, description: ?string, amount: int}>, lewat: array<int, array{nomor: int, pesan: string}>} */
    public function baca(string $berkas, string $ekstensi, CarbonImmutable $sampai): array
    {
        $letak = null;
        $baris = $lewat = [];
        $bertanda = false;
        foreach ($ekstensi === 'xlsx' ? $this->xlsx->baca($berkas) : $this->csv($berkas) as $nomor => $sel) {
            $sel = array_map(fn ($v) => is_string($v) ? trim($v, " \t\n\r\0\x0B'\u{00A0}\u{FEFF}") : $v, $sel);
            if ($letak === null) {
                $letak = $this->letak($sel);
                if ($letak === null && $nomor > 60) {
                    break;
                }

                continue;
            }
            if (count($baris) >= self::BARIS_MAKSIMAL) {
                $this->tolak('Paling banyak '.angka(self::BARIS_MAKSIMAL).' mutasi sekali unggah. Unduh ulang dengan rentang tanggal yang lebih pendek.');
            }
            $jumlah = $this->jumlah($letak, $sel);
            if ($jumlah === null || $jumlah === 0) {
                continue; // baris kosong, sambungan keterangan, atau judul yang diulang
            }
            if ($jumlah === false) {
                $lewat[] = ['nomor' => $nomor, 'pesan' => 'Jumlahnya tidak terbaca.'];

                continue;
            }
            $tanggal = $this->tanggal($sel[$letak['tanggal']] ?? null, $sampai);
            if ($tanggal === null) {
                $lewat[] = ['nomor' => $nomor, 'pesan' => 'Tanggalnya tidak terbaca'.(filled($sel[$letak['tanggal']] ?? null) && is_scalar($sel[$letak['tanggal']]) ? ': '.$sel[$letak['tanggal']] : '').'.'];

                continue;
            }
            $bertanda = $bertanda || $jumlah < 0 || isset($letak['debit']) || $this->tanda($letak, $sel) !== null;
            $ket = implode(' ', array_filter(array_map(fn ($i) => is_scalar($sel[$i] ?? null) ? preg_replace('/\s+/', ' ', (string) $sel[$i]) : null, $letak['keterangan'])));
            $baris[] = ['date' => $tanggal, 'description' => mb_substr($ket, 0, 500) ?: null, 'amount' => $jumlah];
        }
        if ($letak === null) {
            $this->tolak('Judul kolom tidak dikenali. Berkas perlu kolom Tanggal, Keterangan, serta Debit dan Kredit. Berkas contoh bisa diunduh di halaman ini.');
        }
        if ($baris === []) {
            $this->tolak('Tidak ada mutasi yang terbaca di berkas ini.');
        }
        if (! $bertanda) {
            $this->tolak('Uang masuk dan keluar tidak bisa dibedakan. Berkas perlu kolom Debit dan Kredit, atau tanda DB dan CR.');
        }

        return ['baris' => $baris, 'lewat' => $lewat];
    }

    /** @return iterable<int, array<int, ?string>> */
    private function csv(string $berkas): iterable
    {
        $isi = (string) file_get_contents($berkas);
        if (str_contains(substr($isi, 0, 1000), "\0")) {
            $this->tolak('Berkas ini bukan CSV. Jika dari Excel, simpan sebagai .xlsx.');
        }
        if (! mb_check_encoding($isi, 'UTF-8')) {
            $isi = mb_convert_encoding($isi, 'UTF-8', 'Windows-1252');
        }
        $awal = implode("\n", array_slice(preg_split('/\R/', $isi), 0, 30));
        $pemisah = collect([',', ';', "\t"])->sortByDesc(fn ($p) => substr_count($awal, $p))->first();
        $f = fopen('php://temp', 'r+');
        fwrite($f, $isi);
        rewind($f);
        try {
            for ($n = 1; ($b = fgetcsv($f, null, $pemisah, '"', '')) !== false; $n++) {
                yield $n => $b;
            }
        } finally {
            fclose($f);
        }
    }

    /** @return array<string, mixed>|null */
    private function letak(array $sel): ?array
    {
        $letak = ['keterangan' => []];
        foreach ($sel as $i => $v) {
            $j = is_string($v) ? preg_replace('/[^a-z]/', '', mb_strtolower($v)) : '';
            $kunci = match (true) {
                $j === '' || str_contains($j, 'saldo') || str_contains($j, 'balance') => null,
                in_array($j, ['dbcr', 'crdb', 'dc', 'dk', 'debitkredit', 'debetkredit', 'debitcredit', 'tipe', 'type', 'jenis', 'jenistransaksi', 'tipetransaksi'], true) => 'tanda',
                preg_match('/keterangan|uraian|deskripsi|description|remark|berita|rincian/', $j) === 1 => 'keterangan',
                preg_match('/^(tanggal|tgl)|date/', $j) === 1 => 'tanggal',
                preg_match('/debit|debet|pengeluaran|keluar|withdrawal/', $j) === 1 => 'debit',
                preg_match('/kredit|credit|pemasukan|masuk|deposit/', $j) === 1 => 'kredit',
                preg_match('/jumlah|nominal|amount|mutasi|nilai/', $j) === 1 => 'jumlah',
                default => null,
            };
            if ($kunci === 'keterangan') {
                $letak['keterangan'][] = $i;
            } elseif ($kunci) {
                $letak[$kunci] ??= $i;
            }
        }
        if (! isset($letak['tanggal'])) {
            return null;
        }
        if (isset($letak['debit'], $letak['kredit'])) {
            unset($letak['jumlah'], $letak['tanda']);

            return $letak;
        }
        unset($letak['debit'], $letak['kredit']);

        return isset($letak['jumlah']) ? $letak : null;
    }

    /** @return int|false|null null jika kosong, false jika tidak terbaca */
    private function jumlah(array $letak, array $sel): int|false|null
    {
        if (isset($letak['debit'])) {
            [$d, $k] = [$this->uang($sel[$letak['debit']] ?? null), $this->uang($sel[$letak['kredit']] ?? null)];

            return match (true) {
                $d === false || $k === false => false,
                $d === null && $k === null => null,
                default => abs($k ?? 0) - abs($d ?? 0), // ada bank yang menulis debit dengan minus
            };
        }
        $n = $this->uang($sel[$letak['jumlah']] ?? null);

        return is_int($n) && ($t = $this->tanda($letak, $sel)) ? $t * abs($n) : $n;
    }

    /** DB atau CR, di kolomnya sendiri, di belakang angka, atau di sel tanpa judul sesudahnya. */
    private function tanda(array $letak, array $sel): ?int
    {
        $jumlah = $sel[$letak['jumlah'] ?? -1] ?? null;
        $calon = [isset($letak['tanda']) ? ($sel[$letak['tanda']] ?? null) : null, is_string($jumlah) && preg_match('/([a-z]+)\.?$/i', $jumlah, $m) ? $m[1] : null, isset($letak['jumlah']) ? ($sel[$letak['jumlah'] + 1] ?? null) : null];
        foreach ($calon as $c) {
            $t = match (is_string($c) ? mb_strtolower(trim($c, ' .()')) : '') {
                'cr', 'c', 'k', 'kr', 'kredit', 'credit', 'masuk' => 1,
                'db', 'dr', 'd', 'debit', 'debet', 'keluar' => -1,
                default => null,
            };
            if ($t) {
                return $t;
            }
        }

        return null;
    }

    /** "1.250.000,50", "1,250,000.50", "(500)", "Rp 5.000 CR". Sen dibulatkan ke rupiah. */
    private function uang(mixed $v): int|false|null
    {
        if (is_int($v) || is_float($v)) {
            return (int) round($v);
        }
        if (! is_string($v) || in_array($v, ['', '-'], true)) {
            return $v === null || is_string($v) ? null : false;
        }
        if (! preg_match('/\d/', $v)) {
            return null;
        }
        $t = preg_replace('/^(rp|idr)\.?|(db|dr|cr|k|d|c)\.?$|\s|\x{00A0}/iu', '', $v);
        $t = preg_replace('/^(rp|idr)\.?|(db|dr|cr|k|d|c)\.?$/iu', '', $t);
        $minus = str_starts_with($t, '-') || str_ends_with($t, '-') || preg_match('/^\(.*\)$/', $t);
        $t = trim($t, '+-()');
        if (! preg_match('/^\d[\d.,]*$/', $t)) {
            return false;
        }
        // Pemisah terakhir yang diikuti satu atau dua angka adalah desimal; sisanya ribuan.
        [$bulat, $sen] = preg_match('/^(.*)[.,](\d{1,2})$/', $t, $m) ? [$m[1], $m[2]] : [$t, '0'];
        if (! preg_match('/^\d+$|^\d{1,3}(?:([.,])\d{3})(?:\1\d{3})*$/', $bulat) || strlen($bulat = preg_replace('/\D/', '', $bulat)) > 15) {
            return false;
        }
        $n = (int) $bulat + ((int) str_pad($sen, 2, '0') >= 50 ? 1 : 0);

        return $minus ? -$n : $n;
    }

    /** Tanggal tanpa tahun dianggap jatuh sebelum tanggal rekening korannya. */
    private function tanggal(mixed $v, CarbonImmutable $sampai): ?string
    {
        if ($v instanceof DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        if (is_int($v) || is_float($v)) {
            return $v > 20000 && $v < 90000 ? CarbonImmutable::create(1899, 12, 30)->addDays((int) $v)->toDateString() : null;
        }
        if (! is_string($v)) {
            return null;
        }
        [$h, $b, $t] = match (true) {
            preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $v, $m) === 1 => [$m[3], $m[2], $m[1]],
            preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4}|\d{2})(?:\D|$)#', $v, $m) === 1 => [$m[1], $m[2], $m[3]],
            preg_match('#^(\d{1,2})[/-](\d{1,2})$#', $v, $m) === 1 => [$m[1], $m[2], null],
            preg_match('#^(\d{1,2})[ /-]([a-z]{3})[a-z]*(?:[ /-](\d{4}|\d{2}))?(?:\D|$)#i', $v, $m) === 1 => [$m[1], self::BULAN[strtolower($m[2])] ?? 0, $m[3] ?? null],
            default => [0, 0, null],
        };
        $t = match (true) {
            $t === null || $t === '' => sprintf('%02d-%02d', $b, $h) <= $sampai->format('m-d') ? $sampai->year : $sampai->year - 1,
            strlen((string) $t) === 2 => 2000 + (int) $t,
            default => (int) $t,
        };

        return checkdate((int) $b, (int) $h, $t) ? sprintf('%04d-%02d-%02d', $t, $b, $h) : null;
    }

    private function tolak(string $pesan): never
    {
        throw ValidationException::withMessages(['berkas' => $pesan]);
    }
}
