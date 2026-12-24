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
        'lihat-hpp' => ['admin', 'finance', 'viewer'],
        'lihat-penjualan' => ['admin', 'finance', 'sales', 'viewer'],
        'kelola-pesanan-jual' => ['admin', 'finance', 'sales'],
        'lihat-pembelian' => ['admin', 'finance', 'purchasing', 'viewer'],
        'kelola-pesanan-beli' => ['admin', 'finance', 'purchasing'],
        'lihat-stok' => ['admin', 'finance', 'sales', 'purchasing', 'warehouse', 'viewer'],
        'kelola-barang' => ['admin', 'finance', 'warehouse'],
        'lihat-penyesuaian' => ['admin', 'finance', 'warehouse', 'viewer'],
        'draf-penyesuaian' => ['admin', 'finance', 'warehouse'],
    ],

    'uang_maksimal' => 999_999_999_999_999,
    'admin_password' => env('ADMIN_PASSWORD'),
];
