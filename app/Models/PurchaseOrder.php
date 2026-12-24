<?php

namespace App\Models;

class PurchaseOrder extends Order
{
    public const JENIS = Jenis::PesananBeli;

    public const AWALAN = 'PB';
}
