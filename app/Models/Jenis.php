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

    public function slug(): string
    {
        return match ($this) {
            self::Jurnal => 'jurnal-umum',
            self::Kas => 'kas',
            self::Transfer => 'transfer',
            self::SaldoAwal => 'saldo-awal',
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
            self::Kas => 'Penerimaan dan pembayaran',
            self::Transfer => 'Transfer antar rekening',
            self::SaldoAwal => 'Saldo awal',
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
        };
    }

    /** Kemampuan [lihat, kelola]. */
    public function akses(): array
    {
        return ['lihat-pembukuan', 'kelola-pembukuan'];
    }
}
