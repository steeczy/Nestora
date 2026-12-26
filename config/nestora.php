<?php

/*
|--------------------------------------------------------------------------
| Konfigurasi Nestora
|--------------------------------------------------------------------------
| Nilai yang dibaca dari environment disimpan di sini agar tetap tersedia
| ketika konfigurasi di-cache (php artisan config:cache). Memanggil env()
| langsung dari seeder akan mengembalikan null setelah config di-cache.
*/

return [
    /*
     * Lokasi kost yang ditampilkan di landing page. Nama dan alamat berasal
     * dari tautan lokasi resmi yang diberikan pemilik project.
     *
     * KGMID (/g/...) bukan Place ID dan tidak dapat di-resolve oleh embed Maps,
     * sehingga peta memakai query alamat lengkap yang sudah dikonfirmasi.
     * Tombol rute memakai koordinat hasil resolve query tersebut, yang telah
     * diperiksa lewat reverse geocoding: Sondakan, Surakarta.
     */
    'lokasi' => [
        'nama' => env('NESTORA_LOKASI_NAMA', 'Kost Putri Aditya'),
        'alamat' => env(
            'NESTORA_LOKASI_ALAMAT',
            'Jl. Madubronto III, Sondakan, Kec. Laweyan, Kota Surakarta, Jawa Tengah 57147'
        ),
        'latitude' => env('NESTORA_LOKASI_LATITUDE', '-7.5645016'),
        'longitude' => env('NESTORA_LOKASI_LONGITUDE', '110.7915608'),
    ],

    'pengelola' => [
        // Kredensial akun pengelola awal yang dibuat oleh PengelolaSeeder.
        // Password sengaja tidak memiliki nilai default di source code.
        'email' => env('NESTORA_PENGELOLA_EMAIL', 'pengelola@nestora.test'),
        'password' => env('NESTORA_PENGELOLA_PASSWORD'),
        'name' => env('NESTORA_PENGELOLA_NAME', 'Pengelola Kost'),
        'no_hp' => env('NESTORA_PENGELOLA_NO_HP'),
    ],

    // URL publik untuk tautan yang dikirim ke luar aplikasi (mis. WhatsApp).
    // Harus dapat dijangkau penghuni; localhost/IP privat ditolak oleh service.
    'public_url' => env('NESTORA_PUBLIC_URL'),
];
