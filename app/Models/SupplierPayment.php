<?php

namespace App\Models;

class SupplierPayment extends Payment
{
    public const JENIS = Jenis::Bayar;

    public const AWALAN = 'BP';
}
