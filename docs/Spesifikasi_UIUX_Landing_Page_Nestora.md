# Spesifikasi UI/UX Landing Page Nestora

**Versi:** 1.0

**Status:** Acuan implementasi awal

**Arah desain:** Warm Playful Hospitality

---

## 1. Tujuan halaman

Landing page adalah halaman publik Nestora yang dapat dibuka tanpa login. Tujuannya memperkenalkan Nestora, menampilkan pilihan kamar yang memang tersedia, menjelaskan alur pemesanan, dan memberi akses menuju login.

Desain harus terasa hangat, rapi, modern, dan ramah. Hindari gaya hotel mewah yang berlebihan, dekorasi yang tidak relevan, serta klaim operasional yang belum dikonfirmasi.

## 2. Prinsip visual

### 2.1 Palet warna

| Token | Warna | Penggunaan |
|---|---|---|
| Forest Green | `#344B38` | Footer, bidang gelap, aksen kuat |
| Deep Sage | `#536B56` | Tombol utama, aksen navigasi, ikon |
| Warm Ivory | `#F6F1E8` | Latar utama halaman |
| Soft White | `#FFFDF8` | Kartu, panel pencarian, permukaan |
| Soft Terracotta | `#C77B5C` | Aksen kecil, jangan dominan |
| Butter Yellow | `#E8CF91` | Aksen dekoratif terbatas |
| Espresso | `#463B34` | Teks utama pada latar terang |

Komposisi awal: sekitar 60% warna netral, 25% hijau/warna teks gelap, dan 15% aksen. Sesuaikan kontras untuk keterbacaan.

### 2.2 Tipografi

- Heading editorial: `DM Serif Display` atau serif fallback yang serupa.
- Navigasi, label, tombol, dan body: `Plus Jakarta Sans` atau sans-serif fallback.
- Jangan menambahkan font dependency sebelum memeriksa setup asset dan Vite yang sudah ada.

### 2.3 Bentuk dan nuansa

- Foto besar dan layout editorial seperti referensi The Henson.
- Kartu dan panel dengan sudut membulat secukupnya (sekitar 14–20 px).
- Tombol utama berbentuk pill atau rounded, bukan kotak kaku.
- Ikon outline sederhana dan konsisten.
- Animasi ringan saja: transisi navbar, hover, dan accordion.
- Gunakan whitespace yang cukup; jangan menambahkan ornamen tanpa fungsi.

## 3. Struktur landing page

Urutan section ditetapkan sebagai berikut.

### 3.1 Navbar

**Desktop:**
- Logo Nestora di kiri.
- Menu di area tengah: Beranda, Kamar, Tentang, Kontak.
- Tombol Login di kanan.
- Navbar berada di atas hero dan transparan pada posisi scroll paling atas.

**Perilaku saat scroll:**
- Pada posisi paling atas: transparan; logo dan teks navbar putih jika foto hero gelap.
- Setelah melewati area atas hero: latar Soft White, teks Espresso, dengan bayangan/border tipis.
- Saat kembali ke atas: kembali transparan.
- Transisi sekitar 200–300 ms.

**Mobile:** logo di kiri dan tombol menu di kanan. Menu terbuka sebagai panel/dropdown yang mudah digunakan dengan sentuhan.

### 3.2 Hero

- Foto interior/hunian menjadi background lebar dan dominan.
- Tambahkan overlay gelap secukupnya agar teks putih terbaca.
- Tinggi desktop sekitar 80–90vh, menyesuaikan agar panel pencarian tetap terlihat tanpa menutupi fokus foto.
- Judul utama di tengah: `NESTORA`.
- Tagline: `Temukan tempat tinggal yang terasa seperti rumah.`
- CTA: `Jelajahi Kamar`, diarahkan ke section `#kamar`.
- Gunakan logo horizontal pada navbar; judul besar di hero adalah wordmark dekoratif, bukan pengganti logo.

**Aset:** gunakan foto properti milik tim/pengelola setelah tersedia. Untuk tahap awal, gunakan placeholder lokal yang jelas ditandai sebagai sementara. Jangan menyatakan foto placeholder sebagai foto properti Nestora.

### 3.3 Panel pencarian kamar

Panel berada di bagian bawah hero dan mengikuti komposisi referensi.

Kontrol yang sesuai dengan skema saat ini:
- Periode sewa: Harian, Mingguan, Bulanan.
- Tipe kamar: Semua tipe atau nilai tipe yang memang tersedia.
- Tombol `Cari Kamar`.

Panel hanya boleh menjadi form aktif jika `PublicController` benar-benar memproses filter tersebut. Jangan membuat kontrol palsu yang terlihat berfungsi tetapi tidak menghasilkan tindakan.

**Catatan batasan data:** tabel `kamar` saat ini memiliki `harga_harian`, `harga_mingguan`, dan `harga_bulanan`. Jangan menambahkan opsi Tahunan pada UI kecuali requirement dan model data proyek diubah secara resmi.

### 3.4 Tentang Nestora

Layout dua kolom:
- Satu foto pendukung di kiri.
- Label section kecil dan heading serif di kanan.
- Paragraf pendek yang menjelaskan fungsi dan nilai Nestora.
- CTA opsional jika mengarah ke informasi yang benar-benar ada.

Copy sementara yang aman:
- Heading: `Lebih dari sekadar tempat tinggal.`
- Body: `Nestora membantu calon penghuni melihat informasi kamar dan membantu pengelola mengelola proses penyewaan dalam satu sistem.`

Jangan menggunakan klaim seperti “lokasi strategis”, “keamanan 24 jam”, atau “fasilitas lengkap” sebelum dikonfirmasi.

### 3.5 Pilihan Kamar (`#kamar`)

- Heading: `Temukan kamar yang sesuai dengan kebutuhanmu.`
- Desktop: tiga kartu per baris pada lebar layar yang memadai.
- Tablet: dua kartu per baris.
- Mobile: satu kartu per baris.
- Kartu menampilkan informasi dari database, bukan data contoh.

**Sumber data dan atribut yang tersedia pada model Kamar:**
- `no_kamar`
- `tipe`
- `fasilitas`
- `kapasitas`
- `harga_harian`
- `harga_mingguan`
- `harga_bulanan`
- `status_kamar`

**Aturan tampilan:**
- Untuk pengunjung publik, tampilkan kamar dengan status `Kosong` saja.
- Tampilkan hanya tarif yang nilainya tersedia/tidak `NULL`.
- Jangan mengarang nama tipe, harga, kapasitas, fasilitas, atau foto.
- Model saat ini tidak memiliki kolom gambar kamar. Jangan menambah migration atau kolom gambar hanya untuk memenuhi mockup. Gunakan placeholder visual sementara sampai sumber foto dan kebutuhan penyimpanan gambar disepakati.
- Jika belum ada kamar kosong, tampilkan empty state yang informatif, bukan kartu kamar palsu.
- Jangan menampilkan tombol `Pesan` yang mengarah ke proses reservasi sebelum route dan workflow reservasi tersedia. Untuk sementara, CTA section dapat berupa `Lihat Kamar`/tautan ke daftar yang sudah ada.

### 3.6 Fasilitas

Section fasilitas boleh mengikuti gaya horizontal pada mockup, tetapi hanya menampilkan informasi yang telah dikonfirmasi.

Saat ini data yang terverifikasi berada pada atribut teks `fasilitas` per kamar; belum ada katalog fasilitas properti global yang boleh diasumsikan.

Pilihan implementasi:
1. Tampilkan ringkasan fasilitas dari sumber data yang sudah disetujui; atau
2. Sembunyikan section ini pada rilis awal sampai daftar fasilitas umum dikonfirmasi.

Jangan memasukkan Wi-Fi, AC, dapur, laundry, parkir, CCTV, atau keamanan 24 jam sebagai fakta tanpa konfirmasi.

### 3.7 Cara Pemesanan

Gunakan empat langkah sederhana:

1. **Pilih Kamar** — calon penghuni melihat kamar yang tersedia.
2. **Ajukan Pemesanan** — calon penghuni mengisi formulir reservasi.
3. **Tunggu Persetujuan** — pengelola memeriksa dan memberi keputusan.
4. **Aktivasi Akun dan Check-in** — setelah disetujui, calon penghuni mengikuti proses aktivasi akun dan check-in sesuai alur sistem.

Jangan menuliskan SLA/waktu persetujuan atau janji otomatisasi yang belum ditetapkan.

### 3.8 FAQ

Gunakan accordion sederhana. Pertanyaan dan jawaban harus sesuai aturan bisnis yang telah dipastikan. Topik awal yang relevan:
- Periode sewa apa yang tersedia?
- Apakah calon penghuni harus login untuk melihat kamar?
- Bagaimana proses pengajuan pemesanan?
- Apa yang terjadi setelah pemesanan disetujui?

Isi jawaban final perlu diverifikasi terhadap workflow yang sudah diimplementasikan. Jangan menjanjikan metode pembayaran, durasi minimum, deposit, atau jam check-in/out jika belum ditetapkan.

### 3.9 Footer

- Background Forest Green.
- Logo versi terang.
- Navigasi ringkas: Beranda, Kamar, Tentang, Kontak.
- Link Login.
- Informasi kontak hanya ditampilkan jika nomor/email/alamat resmi telah diberikan.
- Ikon media sosial hanya ditampilkan jika akun resmi tersedia.
- Hindari email, alamat, nomor WhatsApp, dan akun media sosial contoh yang tampak pada mockup.

## 4. Pemetaan ke struktur Laravel yang tersedia

Struktur yang tercatat pada dokumentasi project:

| File | Peran dalam implementasi |
|---|---|
| `routes/web.php` | Route halaman publik dan login. Periksa route name aktual sebelum membuat link. |
| `app/Http/Controllers/PublicController.php` | Menyiapkan data yang diperlukan beranda publik, termasuk daftar/filter kamar bila sudah masuk lingkup implementasi. |
| `resources/views/layouts/base.blade.php` | Shell HTML global, asset CSS/JS, dan metadata. Pertahankan agar halaman login/dashboard tidak rusak. |
| `resources/views/layouts/publik.blade.php` | Layout khusus halaman publik tanpa sidebar. Tempatkan navbar/footer global publik bila sesuai struktur aktual. |
| `resources/views/publik/beranda.blade.php` | Entry view halaman landing page; susun section menggunakan Blade partial agar mudah dirawat. |
| `resources/css/app.css` | Style utama dan token warna Nestora yang sudah ada. Audit sebelum mengubah; gunakan token lama dan hindari reset global. |
| `resources/js/app.js` | JavaScript yang sudah digunakan project. Tambahkan hanya perilaku navbar/menu/accordion yang dibutuhkan. |
| `app/Models/Kamar.php` | Sumber data kamar untuk section pilihan kamar. Jangan mengubah aturan model CRUD hanya demi styling. |

**Partial Blade yang disarankan (dibuat bila belum ada):**

```text
resources/views/publik/partials/
├── navbar.blade.php
├── hero.blade.php
├── about.blade.php
├── rooms.blade.php
├── facilities.blade.php
├── booking-steps.blade.php
├── faq.blade.php
└── footer.blade.php
```

`beranda.blade.php` menjadi pengatur urutan `@include` partial. Jangan memindahkan atau mengganti layout dashboard pengelola/penghuni.

## 5. Strategi CSS dan JavaScript

- Audit isi aktual `app.css`, `app.js`, `base.blade.php`, dan `publik.blade.php` terlebih dahulu.
- Gunakan token Nestora yang sudah ada (dokumentasi mencatat token seperti `--nestora-ink`, `--nestora-sage`, `--nestora-beige`, dan `--nestora-line`); verifikasi nama serta nilai aktual sebelum digunakan.
- Scope style landing page di bawah class root seperti `.nestora-public` agar tidak memengaruhi form CRUD kamar, login, atau dashboard.
- Jangan mengganti sistem CSS, menghapus Bootstrap, menambah Tailwind, atau mengubah konfigurasi Vite tanpa alasan dan persetujuan terpisah.
- JavaScript dibatasi pada navbar scroll state, mobile menu, smooth anchor scrolling, dan accordion bila belum ditangani Bootstrap.
- Jangan menambahkan library animasi atau UI dependency baru.

## 6. Responsivitas dan aksesibilitas

- Desktop: layout editorial dan beberapa kolom.
- Tablet: grid dipadatkan, ukuran heading dan jarak disesuaikan.
- Mobile: navigasi ringkas, hero tetap mudah dibaca, panel pencarian berubah menjadi susunan vertikal, kartu kamar satu kolom.
- Tidak boleh ada horizontal overflow.
- Semua tombol dan kontrol memiliki label yang jelas.
- Pastikan kontras teks di atas foto tetap cukup; overlay dapat diperkuat jika diperlukan.
- Hormati `prefers-reduced-motion` untuk mengurangi animasi.

## 7. Batasan perubahan

1. Jangan mengubah migration, schema database, atau seeder untuk pekerjaan UI landing page.
2. Jangan mengubah proses autentikasi, middleware role, CRUD Kamar, atau layout dashboard.
3. Jangan menambahkan data contoh ke database agar landing page terlihat penuh.
4. Jangan membuat klaim fasilitas, harga, lokasi, kontak, atau layanan yang belum dikonfirmasi.
5. Jangan menambahkan fitur reservasi atau pemesanan palsu. Jika workflow belum tersedia, tampilkan CTA yang tidak menjanjikan tindakan yang belum berjalan.
6. Pertahankan semua fungsi yang sudah lulus test.

## 8. Kriteria penerimaan

- Halaman publik tetap dapat diakses tanpa login.
- Login tetap bekerja dan link Login mengarah ke route yang benar.
- Navbar transparan di atas hero dan menjadi solid setelah scroll; teks beralih dari putih ke warna gelap.
- Hero, section, kartu, FAQ, dan footer konsisten dengan identitas visual Nestora.
- Daftar kamar tidak menampilkan data fiktif; hanya kamar kosong dan tarif yang tersedia.
- Bila data kamar kosong, empty state tampil dengan baik.
- Tidak ada link/button yang tampak aktif tetapi tidak berfungsi.
- Tampilan desktop, tablet, dan mobile tidak overflow.
- CRUD Kamar, login, serta dashboard tetap berfungsi.
- Jalankan test suite yang tersedia dan `npm run build` bila sesuai dengan setup Vite aktif; jangan menghapus test yang gagal untuk membuat build tampak berhasil.

---

## 9. Prompt implementasi untuk Antigravity

Gunakan prompt berikut setelah workspace `F:\laragon\www\Nestora` dibuka di Antigravity. Jalankan sebagai satu pekerjaan UI publik, bukan refactor seluruh aplikasi.

> Implementasikan landing page publik Nestora berdasarkan file spesifikasi ini dan mockup landing page pertama yang telah disetujui. Sebelum mengubah apa pun, audit isi aktual `routes/web.php`, `PublicController.php`, `layouts/base.blade.php`, `layouts/publik.blade.php`, `publik/beranda.blade.php`, `resources/css/app.css`, `resources/js/app.js`, `Kamar.php`, dan asset publik. Laporkan struktur aktual serta risiko perubahan secara singkat.
>
> Setelah audit, implementasikan tampilan halaman publik saja. Gunakan Blade partials untuk navbar, hero, about, rooms, facilities (hanya bila ada data yang terverifikasi), booking steps, FAQ, dan footer. Reuse layout, token warna, Bootstrap, Vite, dan asset pipeline yang sudah ada. Jangan mengganti framework CSS atau mengubah konfigurasi dependency.
>
> Sambungkan bagian pilihan kamar hanya ke data `Kamar` yang benar-benar tersedia. Tampilkan status `Kosong` saja dan hanya periode yang memiliki tarif (`harga_harian`, `harga_mingguan`, `harga_bulanan`). Jangan membuat data dummy, jangan menambah kolom/migration, dan jangan menampilkan foto kamar seolah-olah foto properti jika sumbernya belum ada. Jika belum ada data, tampilkan empty state.
>
> Panel filter hanya boleh berfungsi jika controller memproses query filter yang dikirim. Pilihan periode hanya Harian, Mingguan, dan Bulanan sesuai skema saat ini. Jangan menampilkan fitur Tahunan.
>
> Pertahankan autentikasi, middleware, CRUD kamar, serta tampilan dashboard yang sudah ada. Jangan mengubah file tersebut selain perubahan minimum yang benar-benar diperlukan untuk layout publik. Scope CSS landing page agar tidak memengaruhi halaman lain. Buat navbar scroll behavior dan mobile menu sederhana tanpa dependency baru.
>
> Sesudah implementasi, jalankan test suite yang tersedia dan build asset sesuai setup project. Periksa halaman publik pada desktop dan mobile. Laporkan file yang dibuat/diubah, hasil test/build, fungsi yang sudah bekerja, dan bagian yang masih menunggu data/aset. Jangan mengklaim selesai bila ada test/build gagal.

