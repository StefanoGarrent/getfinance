<?php

namespace App\Models;

class Receipt extends Shipment
{
    public const JENIS = Jenis::Penerimaan;

    public const AWALAN = 'TB';
}
