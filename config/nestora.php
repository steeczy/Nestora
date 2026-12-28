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
     * Koordinat tidak di-hardcode; tautan peta memakai tautan lokasi resmi.
     */
    'lokasi' => [
        'nama' => env('NESTORA_LOKASI_NAMA', 'Kost Putri Aditya'),
        'alamat' => env(
            'NESTORA_LOKASI_ALAMAT',
            'Jl. Prawiro Kuat, Ngringin, Condongcatur, Kec. Depok, Kabupaten Sleman, Daerah Istimewa Yogyakarta 55281'
        ),
        'latitude' => env('NESTORA_LOKASI_LATITUDE'),
        'longitude' => env('NESTORA_LOKASI_LONGITUDE'),
        'tautan_maps' => env(
            'NESTORA_LOKASI_MAPS_URL',
            'https://maps.google.com/maps?cs=1&hl=id&sca_esv=6d7ae90fd21a292f&client=safari&hs=7aYW&mstk=AUtExfBra9cuogM57MJjh_rBILzSUO4F9mT8MZturAF2e7pVM4HamoiWcQRN8YdIWm9RvjufJXUJo1J0HqgLAsrUPmx5vsvkY1FrjMgEtn8Wzpc4Ml5bZdFUOygyGi-g_CYyEeZgt-LDzDll7479vZkfTtjYdjY5sbU&pvq=Cg0vZy8xMXJxNGczbXBtEhwQARoHCOsPEAEYAyAAKAEwAjgKkAEBoAEAqAEBSiJrb3N0IHB1dHJpIGFkaXR5YSBLYWJ1cGF0ZW4gU2xlbWFugAEBkAEB&fvr=1&vet=10CAAQoqAOahcKEwio4qTs6POYAxUAAAAAHQAAAAAQCA..i&um=1&ie=UTF-8&fb=1&gl=id&sa=X&ftid=0x2e7a59ef052c69a7:0x11d97a3ef353ce67'
        ),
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
