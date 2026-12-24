<?php

namespace App\Models;

class CustomerPayment extends Payment
{
    public const JENIS = Jenis::TerimaBayar;

    public const AWALAN = 'TP';
}
