<?php

namespace App\Models;

class SalesInvoice extends Invoice
{
    public const JENIS = Jenis::FakturJual;

    public const AWALAN = 'FJ';
}
