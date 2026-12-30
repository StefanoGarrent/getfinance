<?php

use App\Http\Controllers\AkunController;
use App\Http\Controllers\AnggaranController;
use App\Http\Controllers\BarangController;
use App\Http\Controllers\BayarReimburseController;
use App\Http\Controllers\CariController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DokumenController;
use App\Http\Controllers\GudangController;
use App\Http\Controllers\ImporController;
use App\Http\Controllers\KategoriController;
use App\Http\Controllers\KeperluanKasController;
use App\Http\Controllers\KontakController;
use App\Http\Controllers\LampiranController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PajakController;
use App\Http\Controllers\PeriodeController;
use App\Http\Controllers\PerusahaanController;
use App\Http\Controllers\PphController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RekonsiliasiController;
use App\Http\Controllers\SusutOtomatisController;
use App\Http\Controllers\TingkatHargaController;
use App\Http\Controllers\UserController;
use App\Models\Jenis;
use Illuminate\Support\Facades\Route;

Route::pattern('id', '[0-9]{1,18}');
Route::pattern('tahun', '20[0-9]{2}');
Route::pattern('mutasi', '[0-9]{1,18}');
Route::pattern('kelompok', '[0-9]{1,18}');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('/profil', [ProfileController::class, 'edit'])->name('profile');
    Route::put('/profil', [ProfileController::class, 'update']);
    Route::put('/profil/password', [ProfileController::class, 'password'])->name('profile.password');

    Route::middleware('can:kelola-pengguna')->group(function () {
        Route::get('/pengguna', [UserController::class, 'index'])->name('users.index');
        Route::get('/pengguna/baru', [UserController::class, 'create'])->name('users.create');
        Route::post('/pengguna', [UserController::class, 'store'])->name('users.store');
        Route::get('/pengguna/{id}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/pengguna/{id}', [UserController::class, 'update'])->name('users.update');
    });
    Route::middleware('can:kelola-perusahaan')->group(function () {
        Route::get('/perusahaan', [PerusahaanController::class, 'edit'])->name('perusahaan');
        Route::put('/perusahaan', [PerusahaanController::class, 'update']);
        Route::post('/perusahaan/mulai-resmi', [PerusahaanController::class, 'mulaiResmi'])->name('perusahaan.resmi');
    });
    Route::get('/log', LogController::class)->middleware('can:lihat-log')->name('log');

    Route::middleware('can:lihat-pembukuan')->group(function () {
        Route::get('/akun', [AkunController::class, 'index'])->name('akun.index');
        Route::get('/periode', [PeriodeController::class, 'index'])->name('periode');
        Route::get('/anggaran', [AnggaranController::class, 'index'])->name('anggaran.index');
        Route::get('/rekonsiliasi', [RekonsiliasiController::class, 'index'])->name('rekonsiliasi.index');
        Route::get('/rekonsiliasi/contoh', [RekonsiliasiController::class, 'template'])->name('rekonsiliasi.template');
        Route::get('/rekonsiliasi/{id}', [RekonsiliasiController::class, 'show'])->name('rekonsiliasi.show');
        Route::get('/rekonsiliasi/{id}/cetak', [RekonsiliasiController::class, 'print'])->name('rekonsiliasi.print');
    });
    Route::middleware('can:kelola-pembukuan')->group(function () {
        Route::get('/akun/baru', [AkunController::class, 'create'])->name('akun.create');
        Route::post('/akun', [AkunController::class, 'store'])->name('akun.store');
        Route::get('/akun/{id}/edit', [AkunController::class, 'edit'])->name('akun.edit');
        Route::put('/akun/{id}', [AkunController::class, 'update'])->name('akun.update');
        Route::delete('/akun/{id}', [AkunController::class, 'destroy'])->name('akun.destroy');
        Route::post('/periode', [PeriodeController::class, 'store'])->name('periode.store');
        Route::get('/anggaran/{tahun}/{id}', [AnggaranController::class, 'edit'])->name('anggaran.edit');
        Route::put('/anggaran/{tahun}/{id}', [AnggaranController::class, 'update'])->name('anggaran.update');
        Route::post('/anggaran/{tahun}/salin', [AnggaranController::class, 'copy'])->name('anggaran.copy');
        Route::post('/penyusutan-otomatis', SusutOtomatisController::class)->name('susut.otomatis');
        Route::post('/rekonsiliasi', [RekonsiliasiController::class, 'store'])->name('rekonsiliasi.store');
        Route::put('/rekonsiliasi/{id}', [RekonsiliasiController::class, 'update'])->name('rekonsiliasi.update');
        Route::delete('/rekonsiliasi/{id}', [RekonsiliasiController::class, 'destroy'])->name('rekonsiliasi.destroy');
        Route::post('/rekonsiliasi/{id}/unggah', [RekonsiliasiController::class, 'import'])->name('rekonsiliasi.import');
        Route::post('/rekonsiliasi/{id}/otomatis', [RekonsiliasiController::class, 'auto'])->name('rekonsiliasi.auto');
        Route::post('/rekonsiliasi/{id}/cocokkan', [RekonsiliasiController::class, 'match'])->name('rekonsiliasi.match');
        Route::post('/rekonsiliasi/{id}/selesai', [RekonsiliasiController::class, 'finish'])->name('rekonsiliasi.finish');
        Route::post('/rekonsiliasi/{id}/buka', [RekonsiliasiController::class, 'reopen'])->name('rekonsiliasi.reopen');
        Route::post('/rekonsiliasi/{id}/mutasi/{mutasi}/catat', [RekonsiliasiController::class, 'record'])->name('rekonsiliasi.record');
        Route::delete('/rekonsiliasi/{id}/mutasi', [RekonsiliasiController::class, 'clear'])->name('rekonsiliasi.clear');
        Route::delete('/rekonsiliasi/{id}/cocok/{kelompok}', [RekonsiliasiController::class, 'unmatch'])->name('rekonsiliasi.unmatch');
        Route::get('/pajak', [PajakController::class, 'index'])->name('pajak.index');
        Route::put('/pajak', [PajakController::class, 'settings'])->name('pajak.settings');
        Route::get('/pajak/baru', [PajakController::class, 'create'])->name('pajak.create');
        Route::post('/pajak', [PajakController::class, 'store'])->name('pajak.store');
        Route::get('/pajak/{id}/edit', [PajakController::class, 'edit'])->name('pajak.edit');
        Route::put('/pajak/{id}', [PajakController::class, 'update'])->name('pajak.update');
        Route::delete('/pajak/{id}', [PajakController::class, 'destroy'])->name('pajak.destroy');
        Route::get('/pph/baru', [PphController::class, 'create'])->name('pph.create');
        Route::post('/pph', [PphController::class, 'store'])->name('pph.store');
        Route::get('/pph/{id}/edit', [PphController::class, 'edit'])->name('pph.edit');
        Route::put('/pph/{id}', [PphController::class, 'update'])->name('pph.update');
        Route::delete('/pph/{id}', [PphController::class, 'destroy'])->name('pph.destroy');
        Route::get('/tingkat-harga', [TingkatHargaController::class, 'index'])->name('harga.index');
        Route::get('/tingkat-harga/baru', [TingkatHargaController::class, 'create'])->name('harga.create');
        Route::post('/tingkat-harga', [TingkatHargaController::class, 'store'])->name('harga.store');
        Route::get('/tingkat-harga/{id}/edit', [TingkatHargaController::class, 'edit'])->name('harga.edit');
        Route::put('/tingkat-harga/{id}', [TingkatHargaController::class, 'update'])->name('harga.update');
        Route::delete('/tingkat-harga/{id}', [TingkatHargaController::class, 'destroy'])->name('harga.destroy');
        Route::get('/keperluan-kas', [KeperluanKasController::class, 'index'])->name('keperluan.index');
        Route::get('/keperluan-kas/baru', [KeperluanKasController::class, 'create'])->name('keperluan.create');
        Route::post('/keperluan-kas', [KeperluanKasController::class, 'store'])->name('keperluan.store');
        Route::get('/keperluan-kas/{id}/edit', [KeperluanKasController::class, 'edit'])->name('keperluan.edit');
        Route::put('/keperluan-kas/{id}', [KeperluanKasController::class, 'update'])->name('keperluan.update');
        Route::delete('/keperluan-kas/{id}', [KeperluanKasController::class, 'destroy'])->name('keperluan.destroy');
        Route::post('/reimburse/{id}/bayar', BayarReimburseController::class)->name('reimburse.bayar');
        Route::get('/impor', [ImporController::class, 'index'])->name('impor.index');
        Route::post('/impor', [ImporController::class, 'upload'])->name('impor.upload');
        Route::get('/impor/periksa', [ImporController::class, 'preview'])->name('impor.preview');
        Route::post('/impor/simpan', [ImporController::class, 'store'])->name('impor.store');
        Route::delete('/impor', [ImporController::class, 'cancel'])->name('impor.cancel');
        Route::get('/impor/contoh/{nama}', [ImporController::class, 'template'])->name('impor.template');
        Route::get('/kategori', [KategoriController::class, 'index'])->name('kategori.index');
        Route::get('/kategori/baru', [KategoriController::class, 'create'])->name('kategori.create');
        Route::post('/kategori', [KategoriController::class, 'store'])->name('kategori.store');
        Route::get('/kategori/{id}/edit', [KategoriController::class, 'edit'])->name('kategori.edit');
        Route::put('/kategori/{id}', [KategoriController::class, 'update'])->name('kategori.update');
        Route::delete('/kategori/{id}', [KategoriController::class, 'destroy'])->name('kategori.destroy');
    });
    // Laporan dan pencarian memeriksa hak tiap isinya sendiri.
    Route::middleware('can:lihat-stok')->group(function () {
        Route::get('/cari', CariController::class)->name('cari');
        Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
        Route::get('/laporan/{nama}', [LaporanController::class, 'show'])->name('laporan');
        Route::get('/laporan/{nama}/cetak', [LaporanController::class, 'print'])->name('laporan.cetak');
        Route::get('/laporan/{nama}/csv', [LaporanController::class, 'csv'])->name('laporan.csv');
        Route::get('/barang', [BarangController::class, 'index'])->name('barang.index');
        Route::get('/barang/csv', [BarangController::class, 'csv'])->name('barang.csv');
        Route::get('/barang/{id}', [BarangController::class, 'show'])->name('barang.show');
        Route::get('/gudang', [GudangController::class, 'index'])->name('gudang.index');
    });
    Route::middleware('can:kelola-barang')->group(function () {
        foreach (['barang' => BarangController::class, 'gudang' => GudangController::class] as $nama => $kelas) {
            Route::get("/$nama/baru", [$kelas, 'create'])->name("$nama.create");
            Route::post("/$nama", [$kelas, 'store'])->name("$nama.store");
            Route::get("/$nama/{id}/edit", [$kelas, 'edit'])->name("$nama.edit");
            Route::put("/$nama/{id}", [$kelas, 'update'])->name("$nama.update");
            Route::delete("/$nama/{id}", [$kelas, 'destroy'])->name("$nama.destroy");
        }
    });
    Route::delete('/periode', [PeriodeController::class, 'destroy'])->middleware('can:buka-periode')->name('periode.destroy');

    Route::get('/lampiran/{id}', [LampiranController::class, 'show'])->name('lampiran.show');
    Route::delete('/lampiran/{id}', [LampiranController::class, 'destroy'])->name('lampiran.destroy');

    // Hak akses pelanggan dan pemasok berbeda, jadi diperiksa di controller.
    Route::prefix('/{jenis}')->whereIn('jenis', ['pelanggan', 'pemasok'])->name('kontak.')->group(function () {
        Route::get('/', [KontakController::class, 'index'])->name('index');
        Route::get('/csv', [KontakController::class, 'csv'])->name('csv');
        Route::get('/baru', [KontakController::class, 'create'])->name('create');
        Route::post('/', [KontakController::class, 'store'])->name('store');
        Route::get('/{id}', [KontakController::class, 'show'])->name('show');
        Route::get('/{id}/edit', [KontakController::class, 'edit'])->name('edit');
        Route::put('/{id}', [KontakController::class, 'update'])->name('update');
        Route::delete('/{id}', [KontakController::class, 'destroy'])->name('destroy');
    });

    // Hak akses tiap jenis dokumen diperiksa di controller menurut Jenis::akses().
    Route::prefix('/dokumen/{jenis}')->whereIn('jenis', array_map(fn (Jenis $j) => $j->slug(), Jenis::cases()))->name('dokumen.')->group(function () {
        Route::get('/', [DokumenController::class, 'index'])->name('index');
        Route::get('/csv', [DokumenController::class, 'csv'])->name('csv');
        Route::get('/baru', [DokumenController::class, 'create'])->name('create');
        Route::post('/', [DokumenController::class, 'store'])->name('store');
        Route::get('/{id}', [DokumenController::class, 'show'])->name('show');
        Route::get('/{id}/edit', [DokumenController::class, 'edit'])->name('edit');
        Route::put('/{id}', [DokumenController::class, 'update'])->name('update');
        Route::delete('/{id}', [DokumenController::class, 'destroy'])->name('destroy');
        Route::get('/{id}/cetak', [DokumenController::class, 'print'])->name('print');
        Route::post('/{id}/berlakukan', [DokumenController::class, 'post'])->name('post');
        Route::post('/{id}/batalkan', [DokumenController::class, 'void'])->name('void');
        Route::put('/{id}/keterangan', [DokumenController::class, 'memo'])->name('memo');
        Route::post('/{id}/tutup', [DokumenController::class, 'close'])->name('close');
        Route::post('/{id}/salin', [DokumenController::class, 'copy'])->name('copy');
        Route::post('/{id}/lampiran', [LampiranController::class, 'store'])->name('attach');
    });
});
