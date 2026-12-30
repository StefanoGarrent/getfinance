# Get Finance

Pembukuan perusahaan: akun, saldo awal, jurnal, kas dan bank, tutup periode, laporan keuangan, barang, gudang, stok dengan HPP rata-rata, penjualan, pembelian, piutang, utang, PPN dan PPh yang bisa diatur, rekonsiliasi bank, aset tetap, dan anggaran. Data awal bisa diimpor dari Excel.

Dibuat dengan Laravel 13, PHP 8.4 atau lebih baru, MariaDB 10.11 atau MySQL 8, Blade, Tailwind CSS, dan Alpine.js.

## Menjalankan di komputer sendiri

1. Nyalakan MySQL (Laragon), lalu buat database `getfinance` dan `getfinance_test`.
2. Siapkan aplikasi:

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed
npm run build
php artisan serve --port=8020
```

3. Buka http://localhost:8020 dan masuk sebagai `admin`.

Password admin pertama diambil dari `ADMIN_PASSWORD` di `.env`. Jika kosong, password acak ditampilkan sekali di terminal. Ganti lewat halaman Profil.

Data contoh: `php artisan db:seed --class=DemoSeeder` (ditolak di server).

## Aturan inti

- Hanya `App\Services\Pembukuan` yang menulis jurnal. Jurnal tidak pernah diubah atau dihapus.
- Hanya `App\Services\Persediaan` yang menggerakkan stok. Jumlah dihitung sebagai bilangan bulat per sepuluh ribu, tidak pernah float.
- Jual dan beli berbagi tabel (`kind`) dan aturan yang bercermin (`App\Support\Sisi`). Semua sisa dihitung `App\Services\Sisa` dari dokumen yang berlaku, tidak disimpan.
- PPN dinyalakan dan diatur di halaman Pajak (`App\Support\Ppn`, `App\Models\Tax`), dihitung di `App\Support\Nilai`. Kolom `net` selalu nilai sebelum pajak.
- Rekonsiliasi bank (`App\Services\Rekonsiliasi`) hanya menandai baris jurnal, tidak mengubahnya. Berkas bank dibaca `App\Services\MutasiBank` menurut judul kolomnya.
- Penyusutan (`App\Services\AsetTetap`) dihitung dari akumulasi yang seharusnya dikurangi yang sudah dicatat, jadi bulan yang terlewat ikut terkejar.
- Pembayaran, penerimaan, dan reimburse memilih keperluan (`App\Models\CashCategory`) yang sudah tahu akunnya. Bawaannya dipasang `App\Support\BawaanKas`.
- Reimburse menjadi utang (akun sistem `reimburse`) sampai diganti lewat satu kas keluar.
- Dokumen berstatus draf, berlaku, atau batal. `App\Services\ProsesDokumen` memberlakukan, membatalkan, dan menyalin.
- Memberlakukan, membatalkan, dan menutup periode berjalan bergantian dengan mengunci baris `settings.key = buku`.
- Laba ditahan dihitung saat laporan dibuka, tanpa jurnal penutup. Tahun buku Januari sampai Desember.
- Peran dan haknya ada di `config/akses.php`.

Jenis dokumen baru: buat model dengan trait `Dokumen`, tambahkan ke enum `App\Models\Jenis`, lalu isi `FormulirDokumen` dan tampilannya.

## Perintah

| Perintah | Kegunaan |
|---|---|
| `php artisan test` | Semua tes, hanya di database `getfinance_test` |
| `php artisan app:periksa` | Memeriksa apakah semua angka saling cocok. Penyusutan otomatis, jika dinyalakan, dicatat lebih dulu |
| `php artisan app:backup` | Backup database dan lampiran |
| `vendor/bin/pint` | Merapikan kode |

## Live

Situs: https://finance.academykira.com (Rumah Hosting, tanpa SSH). Setiap push ke `main` dites, dipaketkan, dikirim lewat FTP ke folder `masuk`, lalu dipasang oleh `deploy/perbarui.sh` di server. Jika gagal, versi sebelumnya dipakai lagi. Catatannya di `perbarui.log`.

Setiap malam pukul 01.30 server menjalankan `app:periksa` dan `app:backup`; hasilnya di `storage/logs/malam.log`.
