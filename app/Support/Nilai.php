<?php

namespace App\Support;

/** Hitungan harga, diskon, dan total dokumen. PPN nanti ditambahkan di sini. */
final class Nilai
{
    /** Ubah ketikan "10 %", "2,5%", atau "5.000" menjadi "10%", "2.5%", atau "5000". Null jika tidak masuk akal. */
    public static function bacaDiskon(mixed $teks): ?string
    {
        $teks = is_string($teks) ? str_replace(' ', '', $teks) : '';
        if (str_ends_with($teks, '%')) {
            $persen = str_replace(',', '.', substr($teks, 0, -1));

            return preg_match('/^\d{1,3}(\.\d{1,2})?$/', $persen) && bccomp($persen, '100', 2) <= 0 ? $persen.'%' : null;
        }
        $angka = str_replace('.', '', preg_replace('/,0*$/', '', $teks));

        return preg_match('/^\d{1,15}$/', $angka) ? $angka : null;
    }

    public static function diskon(?string $diskon, int $dari): int
    {
        if ($diskon === null || $diskon === '') {
            return 0;
        }

        return min($dari, str_ends_with($diskon, '%')
            ? (int) bcadd(bcdiv(bcmul((string) $dari, substr($diskon, 0, -1), 4), '100', 4), '0.5', 0)
            : (int) $diskon);
    }

    /**
     * Isi amount dan net setiap baris. Diskon dokumen dibagi sebanding nilainya, tanpa selisih pembulatan.
     *
     * @param  array<int, array>  $baris  berisi qty, price, discount
     * @return array{0: array<int, array>, 1: array{subtotal: int, discount_amount: int, total: int}}
     */
    public static function hitung(array $baris, ?string $diskon): array
    {
        $subtotal = 0;
        foreach ($baris as &$b) {
            $kotor = (int) Kuantitas::harga($b['qty'], $b['price']);
            $b['amount'] = $kotor - self::diskon($b['discount'] ?? null, $kotor);
            $subtotal += $b['amount'];
        }
        unset($b);

        $potongan = self::diskon($diskon, $subtotal);
        $jalan = $terbagi = 0;
        foreach ($baris as &$b) {
            $jalan += $b['amount'];
            $sampai = $subtotal > 0 ? Kuantitas::bagian($potongan, $jalan, $subtotal) : 0;
            $b['net'] = $b['amount'] - ($sampai - $terbagi);
            $terbagi = $sampai;
        }

        return [$baris, ['subtotal' => $subtotal, 'discount_amount' => $potongan, 'total' => $subtotal - $potongan]];
    }

    /** Bagian nilai untuk sejumlah barang. Yang terakhir mengambil seluruh sisanya. */
    public static function sebagian(int $nilai, int $jumlah, int $total, int $sisaJumlah, int $sisaNilai): int
    {
        return $jumlah >= $sisaJumlah ? $sisaNilai : min($sisaNilai, Kuantitas::bagian($nilai, $jumlah, $total));
    }
}
