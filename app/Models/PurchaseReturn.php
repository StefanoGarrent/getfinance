<?php

namespace App\Models;

class PurchaseReturn extends TradeReturn
{
    public const JENIS = Jenis::ReturBeli;

    public const AWALAN = 'RB';
}
