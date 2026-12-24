<?php

/** Peran dan apa yang boleh dilakukannya. Diperiksa di server lewat Gate. */
return [
    'peran' => [
        'admin' => 'Admin',
        'finance' => 'Keuangan',
        'sales' => 'Penjualan',
        'purchasing' => 'Pembelian',
        'warehouse' => 'Gudang',
        'viewer' => 'Pemantau',
    ],

    'kemampuan' => [
        'kelola-pengguna' => ['admin'],
        'kelola-perusahaan' => ['admin'],
        'lihat-log' => ['admin'],
        'buka-periode' => ['admin'],
        'kelola-pembukuan' => ['admin', 'finance'],
        'lihat-pembukuan' => ['admin', 'finance', 'viewer'],
    ],

    'uang_maksimal' => 999_999_999_999_999,
    'admin_password' => env('ADMIN_PASSWORD'),
];
