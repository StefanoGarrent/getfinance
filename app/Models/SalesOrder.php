<?php

namespace App\Models;

class SalesOrder extends Order
{
    public const JENIS = Jenis::PesananJual;

    public const AWALAN = 'PJ';
}
