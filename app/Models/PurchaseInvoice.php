<?php

namespace App\Models;

class PurchaseInvoice extends Invoice
{
    public const JENIS = Jenis::FakturBeli;

    public const AWALAN = 'FB';
}
