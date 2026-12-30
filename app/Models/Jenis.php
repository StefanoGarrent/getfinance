<?php

namespace App\Models;

use App\Support\Sisi;
use Illuminate\Database\Eloquent\Model;

/** Jenis dokumen: nilai di database, alamat, nama, model, dan hak aksesnya. */
enum Jenis: string
{
    case Jurnal = 'manual_journal';
    case Kas = 'cash_entry';
    case Transfer = 'cash_transfer';
    case Reimburse = 'reimbursement';
    case SaldoAwal = 'opening_entry';
    case Aset = 'asset';
    case Penyusutan = 'depreciation';
    case Pelepasan = 'asset_disposal';
    case StokAwal = 'opening_stock';
    case PindahGudang = 'stock_transfer';
    case Penyesuaian = 'stock_adjustment';
    case Opname = 'stock_count';
    case Penawaran = 'sales_quote';
    case PesananJual = 'sales_order';
    case Pengiriman = 'delivery';
    case FakturJual = 'sales_invoice';
    case ReturJual = 'sales_return';
    case TerimaBayar = 'customer_payment';
    case PakaiSaldoJual = 'customer_settlement';
    case KembaliJual = 'customer_refund';
    case PesananBeli = 'purchase_order';
    case Penerimaan = 'receipt';
    case FakturBeli = 'purchase_invoice';
    case ReturBeli = 'purchase_return';
    case Bayar = 'supplier_payment';
    case PakaiSaldoBeli = 'supplier_settlement';
    case KembaliBeli = 'supplier_refund';

    /** @return array{0: string, 1: string, 2: class-string<Model>, 3: array{0: string, 1: string, 2: string}} alamat, nama, model, [lihat, buat draf, berlakukan dan batalkan] */
    private function data(): array
    {
        $buku = ['lihat-pembukuan', 'kelola-pembukuan', 'kelola-pembukuan'];
        $jual = ['lihat-penjualan', 'kelola-pembukuan', 'kelola-pembukuan'];
        $beli = ['lihat-pembelian', 'kelola-pembukuan', 'kelola-pembukuan'];
        $pesanJual = ['lihat-penjualan', 'kelola-pesanan-jual', 'kelola-pesanan-jual'];
        $gudang = ['lihat-stok', 'kelola-barang', 'kelola-barang'];
        $koreksi = ['lihat-penyesuaian', 'draf-penyesuaian', 'kelola-pembukuan'];

        return match ($this) {
            self::Jurnal => ['jurnal-umum', 'Jurnal umum', ManualJournal::class, $buku],
            self::Kas => ['kas', 'Kas masuk dan keluar', CashEntry::class, $buku],
            self::Transfer => ['transfer', 'Transfer antar rekening', CashTransfer::class, $buku],
            self::Reimburse => ['reimburse', 'Reimburse', Reimbursement::class, $buku],
            self::SaldoAwal => ['saldo-awal', 'Saldo awal', OpeningEntry::class, $buku],
            self::Aset => ['aset', 'Aset tetap', Asset::class, $buku],
            self::Penyusutan => ['penyusutan', 'Penyusutan', Depreciation::class, $buku],
            self::Pelepasan => ['pelepasan-aset', 'Pelepasan aset', AssetDisposal::class, $buku],
            self::StokAwal => ['stok-awal', 'Stok awal', OpeningStock::class, $buku],
            self::PindahGudang => ['pindah-gudang', 'Pindah gudang', StockTransfer::class, $gudang],
            self::Penyesuaian => ['penyesuaian-stok', 'Penyesuaian stok', StockAdjustment::class, $koreksi],
            self::Opname => ['stok-opname', 'Stok opname', StockCount::class, $koreksi],
            self::Penawaran => ['penawaran', 'Penawaran', SalesQuote::class, $pesanJual],
            self::PesananJual => ['pesanan-jual', 'Pesanan penjualan', SalesOrder::class, $pesanJual],
            self::Pengiriman => ['pengiriman', 'Pengiriman barang', Delivery::class, $gudang],
            self::FakturJual => ['faktur-jual', 'Faktur penjualan', SalesInvoice::class, $jual],
            self::ReturJual => ['retur-jual', 'Retur penjualan', SalesReturn::class, $jual],
            self::TerimaBayar => ['terima-pembayaran', 'Penerimaan pembayaran', CustomerPayment::class, $jual],
            self::PakaiSaldoJual => ['pakai-saldo-pelanggan', 'Pemakaian saldo pelanggan', CustomerSettlement::class, $jual],
            self::KembaliJual => ['pengembalian-pelanggan', 'Pengembalian uang ke pelanggan', CustomerRefund::class, $jual],
            self::PesananBeli => ['pesanan-beli', 'Pesanan pembelian', PurchaseOrder::class, ['lihat-pembelian', 'kelola-pesanan-beli', 'kelola-pesanan-beli']],
            self::Penerimaan => ['penerimaan-barang', 'Penerimaan barang', Receipt::class, $gudang],
            self::FakturBeli => ['faktur-beli', 'Faktur pembelian', PurchaseInvoice::class, $beli],
            self::ReturBeli => ['retur-beli', 'Retur pembelian', PurchaseReturn::class, $beli],
            self::Bayar => ['pembayaran', 'Pembayaran ke pemasok', SupplierPayment::class, $beli],
            self::PakaiSaldoBeli => ['pakai-saldo-pemasok', 'Pemakaian saldo pemasok', SupplierSettlement::class, $beli],
            self::KembaliBeli => ['pengembalian-pemasok', 'Pengembalian uang dari pemasok', SupplierRefund::class, $beli],
        };
    }

    public function slug(): string
    {
        return $this->data()[0];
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
        return $this->data()[1];
    }

    /** @return class-string<Model> */
    public function model(): string
    {
        return $this->data()[2];
    }

    /** Kemampuan [lihat, buat draf, berlakukan dan batalkan]. */
    public function akses(): array
    {
        return $this->data()[3];
    }

    /** Dokumen stok di luar jual beli. */
    public function berstok(): bool
    {
        return in_array($this, [self::StokAwal, self::PindahGudang, self::Penyesuaian, self::Opname], true);
    }

    public function aset(): bool
    {
        return in_array($this, [self::Aset, self::Penyusutan, self::Pelepasan], true);
    }

    /** Sisi jual atau beli, atau null untuk dokumen lain. */
    public function sisi(): ?Sisi
    {
        return match ($this) {
            self::Penawaran, self::PesananJual, self::Pengiriman, self::FakturJual, self::ReturJual, self::TerimaBayar, self::PakaiSaldoJual, self::KembaliJual => Sisi::Jual,
            self::PesananBeli, self::Penerimaan, self::FakturBeli, self::ReturBeli, self::Bayar, self::PakaiSaldoBeli, self::KembaliBeli => Sisi::Beli,
            default => null,
        };
    }

    /** Tahap yang sama di kedua sisi: pesanan, kirim, faktur, retur, bayar, saldo, kembali. */
    public function tahap(): ?string
    {
        return match ($this) {
            self::Penawaran, self::PesananJual, self::PesananBeli => 'pesanan',
            self::Pengiriman, self::Penerimaan => 'kirim',
            self::FakturJual, self::FakturBeli => 'faktur',
            self::ReturJual, self::ReturBeli => 'retur',
            self::TerimaBayar, self::Bayar => 'bayar',
            self::PakaiSaldoJual, self::PakaiSaldoBeli => 'saldo',
            self::KembaliJual, self::KembaliBeli => 'kembali',
            default => null,
        };
    }

    public static function dari(Sisi $sisi, string $tahap): self
    {
        foreach (self::cases() as $jenis) {
            if ($jenis !== self::Penawaran && $jenis->sisi() === $sisi && $jenis->tahap() === $tahap) {
                return $jenis;
            }
        }
        throw new \LogicException("Tahap {$tahap} tidak ada.");
    }

    /** Menggerakkan stok saat berlaku. */
    public function bergerak(): bool
    {
        return $this->berstok() || in_array($this->tahap(), ['kirim', 'faktur', 'retur'], true);
    }

    /** Boleh berlaku tanpa jurnal: pesanan, aset yang nilainya sudah ada di buku, atau dokumen yang nilainya nol. */
    public function jurnalOpsional(): bool
    {
        return $this->bergerak() || $this === self::Aset || in_array($this->tahap(), ['pesanan', 'saldo'], true);
    }

    /** Akun kendali yang boleh diisi dokumen ini. */
    public function kendali(): array
    {
        return match (true) {
            $this->berstok() => ['inventory'],
            $this === self::Kas, $this === self::Reimburse => ['reimburse'],
            $this->sisi() !== null => ['inventory', $this->sisi()->tagihan(), $this->sisi()->uangMuka(), $this->sisi()->antara()],
            default => [],
        };
    }
}
