<?php

namespace App\Models;

class CustomerRefund extends Refund
{
    public const JENIS = Jenis::KembaliJual;

    public const AWALAN = 'KJ';
}
