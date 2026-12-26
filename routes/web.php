<?php

use App\Http\Controllers\PembayaranOnlineController;
use App\Http\Controllers\AktivasiAkunController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CheckinPengelolaController;
use App\Http\Controllers\CheckinPenghuniController;
use App\Http\Controllers\CheckoutPengelolaController;
use App\Http\Controllers\CheckoutPenghuniController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\KamarController;
use App\Http\Controllers\LaporanKeuanganController;
use App\Http\Controllers\MidtransNotificationController;
use App\Http\Controllers\NotifikasiController;
use App\Http\Controllers\PembayaranController;
use App\Http\Controllers\PemesananController;
use App\Http\Controllers\PemesananPengelolaController;
use App\Http\Controllers\PenghuniController;
use App\Http\Controllers\PenghuniDashboardController;
use App\Http\Controllers\PengaturanPenghuniController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\RiwayatPembayaranPengelolaController;
use App\Http\Controllers\RiwayatPembayaranPenghuniController;
use App\Http\Controllers\TagihanController;
use App\Http\Controllers\TagihanPenghuniController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Publik — tanpa autentikasi
|--------------------------------------------------------------------------
| SRS §6.1.a.6: Calon Penghuni dapat mengajukan reservasi tanpa akun.
*/
Route::get('/', [PublicController::class, 'beranda'])->name('beranda');

// Pengajuan pemesanan oleh Calon Penghuni (FR-04b). Dibatasi per IP agar
// formulir publik tidak bisa dibanjiri pengajuan.
Route::get('/pemesanan/{kamar}', [PemesananController::class, 'create'])
    ->middleware('throttle:60,1')
    ->name('pemesanan.create');

Route::post('/pemesanan', [PemesananController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('pemesanan.store');

// Konfirmasi hanya dapat dibuka pada sesi yang membuat pemesanan tersebut.
Route::get('/pemesanan/{pemesanan}/konfirmasi', [PemesananController::class, 'konfirmasi'])
    ->middleware('throttle:60,1')
    ->name('pemesanan.konfirmasi');

// Aktivasi akun penghuni lewat tautan bertoken (AD11, FR-05f). Publik tanpa
// autentikasi; GET tidak mengonsumsi token, hanya POST yang berhasil.
Route::get('/aktivasi/{token}', [AktivasiAkunController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('aktivasi.show');

Route::post('/aktivasi/{token}', [AktivasiAkunController::class, 'simpan'])
    ->middleware('throttle:10,1')
    ->name('aktivasi.simpan');

Route::post('/midtrans/notification', [MidtransNotificationController::class, 'handle'])
    ->name('midtrans.notification');

/*
|--------------------------------------------------------------------------
| Autentikasi (FR-01)
|--------------------------------------------------------------------------
*/
Route::get('/login', [AuthController::class, 'showLogin'])->middleware('guest')->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('guest');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

/*
|--------------------------------------------------------------------------
| Penghuni (AD12, FR-06a–c)
|--------------------------------------------------------------------------
| Route model binding memakai primary key DetailPemesanan, yaitu id_detail.
*/
Route::middleware(['auth', 'role:penghuni'])->prefix('penghuni')->name('penghuni.')->group(function () {
    Route::get('/dashboard', [PenghuniDashboardController::class, 'index'])->name('dashboard');
    Route::get('/checkin', [CheckinPenghuniController::class, 'index'])->name('checkin.index');
    Route::get('/checkin/{detail}', [CheckinPenghuniController::class, 'show'])->name('checkin.show');
    Route::post('/checkin/{detail}/ajukan', [CheckinPenghuniController::class, 'ajukan'])->name('checkin.ajukan');

    // Pengajuan check-out (NST-007, FR-07a–c).
    Route::get('/checkout', [CheckoutPenghuniController::class, 'index'])->name('checkout.index');
    Route::get('/checkout/{detail}', [CheckoutPenghuniController::class, 'show'])->name('checkout.show');
    Route::post('/checkout/{detail}/ajukan', [CheckoutPenghuniController::class, 'ajukan'])->name('checkout.ajukan');

    // Melihat tagihan sewa milik sendiri (NST-013, FR-13).
    Route::get('/tagihan', [TagihanPenghuniController::class, 'index'])->name('tagihan.index');
    Route::get('/tagihan/{tagihan}', [TagihanPenghuniController::class, 'show'])->name('tagihan.show');
    // Memulai pembayaran online melalui Midtrans (NST-010).
    Route::post('/tagihan/{tagihan}/bayar-online', [PembayaranOnlineController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('tagihan.bayar-online');

    // Riwayat pembayaran milik sendiri (NST-014, FR-14).
    Route::get('/riwayat-pembayaran', [RiwayatPembayaranPenghuniController::class, 'index'])->name('riwayat-pembayaran.index');

    // Notifikasi dalam sistem (NST-016 Fase 1, FR-16).
    Route::get('/notifikasi', [NotifikasiController::class, 'index'])->name('notifikasi.index');
    Route::post('/notifikasi/baca-semua', [NotifikasiController::class, 'bacaSemua'])->name('notifikasi.baca-semua');
    Route::post('/notifikasi/{notifikasi}/baca', [NotifikasiController::class, 'baca'])->name('notifikasi.baca');

    // Persetujuan pengingat tagihan WhatsApp milik sendiri.
    Route::get('/pengaturan', [PengaturanPenghuniController::class, 'index'])->name('pengaturan.index');
    Route::post('/pengaturan/whatsapp', [PengaturanPenghuniController::class, 'whatsapp'])->name('pengaturan.whatsapp');
});

/*
|--------------------------------------------------------------------------
| Pengelola Kost (§5.1.2.3c)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:pengelola'])->prefix('pengelola')->name('pengelola.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::resource('kamar', KamarController::class);

    // Pengelolaan data penghuni (NST-002, FR-02). Hanya akun role Penghuni yang dilayani.
    Route::get('/penghuni', [PenghuniController::class, 'index'])->name('penghuni.index');
    Route::get('/penghuni/create', [PenghuniController::class, 'create'])->name('penghuni.create');
    Route::post('/penghuni', [PenghuniController::class, 'store'])->name('penghuni.store');
    Route::get('/penghuni/{penghuni}', [PenghuniController::class, 'show'])->name('penghuni.show');
    Route::get('/penghuni/{penghuni}/edit', [PenghuniController::class, 'edit'])->name('penghuni.edit');
    Route::put('/penghuni/{penghuni}', [PenghuniController::class, 'update'])->name('penghuni.update');
    Route::delete('/penghuni/{penghuni}', [PenghuniController::class, 'destroy'])->name('penghuni.destroy');
    Route::post('/penghuni/{penghuni}/kirim-ulang-aktivasi', [PenghuniController::class, 'kirimUlangAktivasi'])
        ->middleware('throttle:5,1')
        ->name('penghuni.kirim-ulang-aktivasi');

    // Pengajuan pemesanan (NST-005, FR-04e–g). Keputusan wajib POST, tidak GET.
    Route::get('/pemesanan', [PemesananPengelolaController::class, 'index'])->name('pemesanan.index');
    Route::get('/pemesanan/{pemesanan}', [PemesananPengelolaController::class, 'show'])->name('pemesanan.show');
    Route::post('/pemesanan/{pemesanan}/setujui', [PemesananPengelolaController::class, 'setujui'])->name('pemesanan.setujui');
    Route::post('/pemesanan/{pemesanan}/tolak', [PemesananPengelolaController::class, 'tolak'])->name('pemesanan.tolak');

    // Pembuatan akun dan pengiriman ulang email aktivasi untuk pengajuan Disetujui (AD11, NST-005).
    Route::post('/pemesanan/{pemesanan}/buat-akun', [PemesananPengelolaController::class, 'buatAkun'])
        ->middleware('throttle:5,1')
        ->name('pemesanan.buat-akun');

    // Verifikasi pengajuan check-in (AD12, FR-06e–h).
    Route::get('/checkin', [CheckinPengelolaController::class, 'index'])->name('checkin.index');
    Route::get('/checkin/{detail}', [CheckinPengelolaController::class, 'show'])->name('checkin.show');
    Route::post('/checkin/{detail}/setujui', [CheckinPengelolaController::class, 'setujui'])->name('checkin.setujui');
    Route::post('/checkin/{detail}/tolak', [CheckinPengelolaController::class, 'tolak'])->name('checkin.tolak');

    // Verifikasi pengajuan check-out (NST-007, FR-07e–h).
    Route::get('/checkout', [CheckoutPengelolaController::class, 'index'])->name('checkout.index');
    Route::get('/checkout/{detail}', [CheckoutPengelolaController::class, 'show'])->name('checkout.show');
    Route::post('/checkout/{detail}/setujui', [CheckoutPengelolaController::class, 'setujui'])->name('checkout.setujui');
    Route::post('/checkout/{detail}/tolak', [CheckoutPengelolaController::class, 'tolak'])->name('checkout.tolak');

    // Pembuatan dan daftar tagihan sewa (NST-008).
    Route::get('/tagihan', [TagihanController::class, 'index'])->name('tagihan.index');
    Route::post('/tagihan/buat', [TagihanController::class, 'buat'])->name('tagihan.buat');

    // Pencatatan pembayaran tunai (NST-009).
    Route::post('/tagihan/{tagihan}/bayar', [PembayaranController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('tagihan.bayar');

    // Riwayat tagihan dan pembayaran seluruh penghuni (NST-014, FR-14).
    Route::get('/riwayat-pembayaran', [RiwayatPembayaranPengelolaController::class, 'index'])->name('riwayat-pembayaran.index');

    // Laporan keuangan bulanan (NST-015, FR-15).
    Route::get('/laporan-keuangan', [LaporanKeuanganController::class, 'index'])->name('laporan-keuangan.index');

    // Notifikasi dalam sistem (NST-016 Fase 1, FR-16).
    Route::get('/notifikasi', [NotifikasiController::class, 'index'])->name('notifikasi.index');
    Route::post('/notifikasi/baca-semua', [NotifikasiController::class, 'bacaSemua'])->name('notifikasi.baca-semua');
    Route::post('/notifikasi/{notifikasi}/baca', [NotifikasiController::class, 'baca'])->name('notifikasi.baca');
});
