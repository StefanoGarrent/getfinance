<?php

namespace App\Models;

class SalesQuote extends Order
{
    public const JENIS = Jenis::Penawaran;

    public const AWALAN = 'PN';
}
