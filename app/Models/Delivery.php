<?php

namespace App\Models;

class Delivery extends Shipment
{
    public const JENIS = Jenis::Pengiriman;

    public const AWALAN = 'SJ';
}
