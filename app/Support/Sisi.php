<?php

namespace App\Support;

/** Sisi jual atau beli. Aturan keduanya bercermin; perbedaannya dikumpulkan di sini. */
enum Sisi: string
{
    case Jual = 'sales';
    case Beli = 'purchase';

    public function jual(): bool
    {
        return $this === self::Jual;
    }

    /** Akun piutang atau utang. */
    public function tagihan(): string
    {
        return $this->jual() ? 'receivable' : 'payable';
    }

    public function uangMuka(): string
    {
        return $this->jual() ? 'customer_deposit' : 'supplier_deposit';
    }

    /** Akun PPN keluaran atau masukan. */
    public function ppn(): string
    {
        return $this->jual() ? 'vat_out' : 'vat_in';
    }

    /** Barang yang sudah dikirim atau diterima tetapi belum difakturkan. */
    public function antara(): string
    {
        return $this->jual() ? 'delivered' : 'received';
    }

    public function kontak(): string
    {
        return $this->jual() ? 'Pelanggan' : 'Pemasok';
    }

    public function kolomKontak(): string
    {
        return $this->jual() ? 'is_customer' : 'is_supplier';
    }
}
