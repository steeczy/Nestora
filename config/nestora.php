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
    'pengelola' => [
        // Kredensial akun pengelola awal yang dibuat oleh PengelolaSeeder.
        // Password sengaja tidak memiliki nilai default di source code.
        'email' => env('NESTORA_PENGELOLA_EMAIL', 'pengelola@nestora.test'),
        'password' => env('NESTORA_PENGELOLA_PASSWORD'),
        'name' => env('NESTORA_PENGELOLA_NAME', 'Pengelola Kost'),
        'no_hp' => env('NESTORA_PENGELOLA_NO_HP'),
    ],
];
