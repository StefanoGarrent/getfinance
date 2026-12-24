<?php

namespace App\Support;

/** Jumlah barang sampai 4 angka di belakang koma, dihitung sebagai bilangan bulat (1 = 0,0001). */
final class Kuantitas
{
    public const SATU = 10_000;

    /** "12.5" menjadi 125000. */
    public static function int(string|int|null $qty): int
    {
        return (int) bcmul((string) ($qty ?? 0), (string) self::SATU, 0);
    }

    /** 125000 menjadi "12.5000", siap disimpan. */
    public static function desimal(int $n): string
    {
        return bcdiv((string) $n, (string) self::SATU, 4);
    }

    /** 125000 menjadi "12,5". */
    public static function teks(int $n): string
    {
        return jumlah(self::desimal($n));
    }

    /** nilai × jumlah ÷ total, dibulatkan setengah ke atas. Semua tidak boleh negatif. */
    public static function bagian(int $nilai, int $jumlah, int $total): int
    {
        $atas = bcadd(bcmul(bcmul('2', (string) $nilai, 0), (string) $jumlah, 0), (string) $total, 0);

        return (int) bcdiv($atas, bcmul('2', (string) $total, 0), 0);
    }

    /** Harga satuan × jumlah dalam rupiah, dibulatkan setengah ke atas. */
    public static function harga(string $qty, string $harga): string
    {
        return bcadd(bcmul($qty, $harga, 8), '0.5', 0);
    }

    /** Ubah ke satuan dasar, dibulatkan ke 4 angka di belakang koma. */
    public static function dasar(string $qty, string $faktor): string
    {
        return bcadd(bcmul($qty, $faktor, 8), '0.00005', 4);
    }
}
