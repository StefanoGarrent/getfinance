<?php

namespace App\Support;

use App\Models\Tax;

/** Hitungan harga, diskon, pajak, dan total dokumen. */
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
     * Isi amount, net, dan tax setiap baris. Diskon dan pajak dibagi sebanding nilainya, tanpa selisih pembulatan.
     * Net selalu nilai sebelum pajak, juga jika harganya diketik sudah termasuk pajak.
     *
     * @param  array<int, array>  $baris  berisi qty, price, discount, dan tax_id bila berpajak
     * @param  iterable<Tax>  $tarif  semua tarif yang disebut di baris
     * @return array{0: array<int, array>, 1: array{subtotal: int, discount_amount: int, tax_total: int, total: int}}
     */
    public static function hitung(array $baris, ?string $diskon, bool $termasuk = false, iterable $tarif = []): array
    {
        $subtotal = 0;
        foreach ($baris as &$b) {
            $kotor = (int) Kuantitas::harga($b['qty'], $b['price']);
            $b['amount'] = $kotor - self::diskon($b['discount'] ?? null, $kotor);
            $b['tax'] = 0;
            $subtotal += $b['amount'];
        }
        unset($b);

        $potongan = self::diskon($diskon, $subtotal);
        foreach (self::bagiRata($potongan, array_column($baris, 'amount')) as $i => $bagian) {
            $baris[$i]['net'] = $baris[$i]['amount'] - $bagian;
        }

        $pajak = 0;
        foreach ($tarif as $t) {
            $kena = array_keys(array_filter($baris, fn ($b) => (int) ($b['tax_id'] ?? 0) === $t->id));
            $nilai = array_map(fn ($i) => $baris[$i]['net'], $kena);
            $jumlah = $termasuk ? $t->terkandung(array_sum($nilai)) : $t->dari(array_sum($nilai));
            foreach (self::bagiRata($jumlah, $nilai) as $n => $bagian) {
                $baris[$kena[$n]]['tax'] = $bagian;
                $baris[$kena[$n]]['net'] -= $termasuk ? $bagian : 0;
            }
            $pajak += $jumlah;
        }

        return [$baris, ['subtotal' => $subtotal, 'discount_amount' => $potongan, 'tax_total' => $pajak, 'total' => $subtotal - $potongan + ($termasuk ? 0 : $pajak)]];
    }

    /**
     * Bagi satu jumlah sebanding bobotnya. Hasilnya selalu berjumlah tepat.
     *
     * @param  array<int, int>  $bobot
     * @return array<int, int>
     */
    private static function bagiRata(int $jumlah, array $bobot): array
    {
        $total = array_sum($bobot);
        $jalan = $terbagi = 0;
        $hasil = [];
        foreach ($bobot as $i => $b) {
            $jalan += $b;
            $sampai = $total > 0 ? Kuantitas::bagian($jumlah, $jalan, $total) : 0;
            $hasil[$i] = $sampai - $terbagi;
            $terbagi = $sampai;
        }

        return $hasil;
    }

    /** Bagian nilai untuk sejumlah barang. Yang terakhir mengambil seluruh sisanya. */
    public static function sebagian(int $nilai, int $jumlah, int $total, int $sisaJumlah, int $sisaNilai): int
    {
        return $jumlah >= $sisaJumlah ? $sisaNilai : min($sisaNilai, Kuantitas::bagian($nilai, $jumlah, $total));
    }
}
