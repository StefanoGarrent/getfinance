<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Jenis dokumen: nilai di database, alamat, awalan nomor, dan modelnya. */
enum Jenis: string
{
    case Jurnal = 'manual_journal';
    case Kas = 'cash_entry';
    case Transfer = 'cash_transfer';
    case SaldoAwal = 'opening_entry';
    case StokAwal = 'opening_stock';
    case PindahGudang = 'stock_transfer';
    case Penyesuaian = 'stock_adjustment';
    case Opname = 'stock_count';

    public function slug(): string
    {
        return match ($this) {
            self::Jurnal => 'jurnal-umum',
            self::Kas => 'kas',
            self::Transfer => 'transfer',
            self::SaldoAwal => 'saldo-awal',
            self::StokAwal => 'stok-awal',
            self::PindahGudang => 'pindah-gudang',
            self::Penyesuaian => 'penyesuaian-stok',
            self::Opname => 'stok-opname',
        };
    }

    public static function fromSlug(string $slug): self
    {
        foreach (self::cases() as $jenis) {
            if ($jenis->slug() === $slug) {
                return $jenis;
            }
        }
        abort(404);
    }

    public function nama(): string
    {
        return match ($this) {
            self::Jurnal => 'Jurnal umum',
            self::Kas => 'Kas masuk dan keluar',
            self::Transfer => 'Transfer antar rekening',
            self::SaldoAwal => 'Saldo awal',
            self::StokAwal => 'Stok awal',
            self::PindahGudang => 'Pindah gudang',
            self::Penyesuaian => 'Penyesuaian stok',
            self::Opname => 'Stok opname',
        };
    }

    /** @return class-string<Model> */
    public function model(): string
    {
        return match ($this) {
            self::Jurnal => ManualJournal::class,
            self::Kas => CashEntry::class,
            self::Transfer => CashTransfer::class,
            self::SaldoAwal => OpeningEntry::class,
            self::StokAwal => OpeningStock::class,
            self::PindahGudang => StockTransfer::class,
            self::Penyesuaian => StockAdjustment::class,
            self::Opname => StockCount::class,
        };
    }

    /** Dokumen yang menggerakkan stok. */
    public function berstok(): bool
    {
        return in_array($this, [self::StokAwal, self::PindahGudang, self::Penyesuaian, self::Opname], true);
    }

    /** Kemampuan [lihat, buat draf, berlakukan dan batalkan]. */
    public function akses(): array
    {
        return match ($this) {
            self::PindahGudang => ['lihat-stok', 'kelola-barang', 'kelola-barang'],
            self::Penyesuaian, self::Opname => ['lihat-penyesuaian', 'draf-penyesuaian', 'kelola-pembukuan'],
            default => ['lihat-pembukuan', 'kelola-pembukuan', 'kelola-pembukuan'],
        };
    }
}
