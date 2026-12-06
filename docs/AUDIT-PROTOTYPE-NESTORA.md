# Audit Prototype NESTORA (Figma Make Reference)

**Tanggal audit:** 2026-12-04
**Sumber:** `Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/` — dibaca langsung dari file, bukan dari nama folder
**Stack prototype:** React 19 + Vite 8 + Tailwind CSS v4 + TypeScript 5.7 (`package.json`). Tidak ada React Router, tidak ada state library, tidak ada backend.
**Status SRS:** **TIDAK DITEMUKAN.** Perbandingan terhadap SRS **belum dapat dilakukan** — lihat §9.

---

## 0. Ringkasan eksekutif

Prototype adalah **SPA satu file shell** dengan 2 role (Pengelola / Penghuni), 12 halaman, 16 modal/dialog, dan state global in-memory. Semua interaksi benar-benar berjalan (bukan mockup statis), tetapi **tidak ada autentikasi, tidak ada routing URL, dan tidak ada persistensi** — reload halaman mengembalikan semua data ke seed demo.

| Aspek | Temuan |
|---|---|
| Jumlah halaman | 12 (5 Pengelola + 7 Penghuni) |
| Jumlah modal | 16 |
| Entitas domain | 8 (Room, Resident, Invoice, Tx, Req, Notif, Occ, Activity) |
| Aksi mutasi state | 14 |
| Integrasi eksternal | **Nol** (Midtrans hanya simulasi, foto hanya asset statis) |
| Persistensi | **Nol** (`useState` + `structuredClone`) |
| Autentikasi | **Nol** (toggle role di sidebar) |
| Routing | **Nol** (navigasi via state `nav.page`) |

Berkas inti:

| Berkas | Baris | Peran |
|---|---|---|
| [App.tsx](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/App.tsx) | 100 | Shell, sidebar, header, routing state |
| [store.tsx](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx) | 266 | Tipe domain, seed data, semua aksi mutasi |
| [ui.tsx](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/ui.tsx) | 209 | Primitif UI: Icon, Btn, Badge, Modal, Table, dll |
| [admin.tsx](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/admin.tsx) | 404 | 5 halaman Pengelola |
| [resident.tsx](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/resident.tsx) | 234 | 7 halaman Penghuni + simulasi Midtrans |
| [rooms.tsx](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/rooms.tsx) | 65 | Galeri foto, fakta kamar, preview kamar |
| [index.css](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/index.css) | 48 | Design token Tailwind v4 |

---

## 1. Model domain (sumber kebenaran untuk skema DB)

Didefinisikan di [store.tsx#L14-L32](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx#L14-L32).

| Entitas | Field | Enum status |
|---|---|---|
| `Room` | `id, number, floor, type, price, status, facilities` | `Tersedia`, `Terisi`, `Dipesan`, `Perawatan` |
| `Resident` | `id, name, phone, email, roomId (nullable), status, since` | `Aktif`, `Calon`, `Keluar` |
| `Invoice` | `id, no, residentId, roomId, periodKey, amount, due, status, createdAt` | `Belum Dibayar`, `Menunggu Pembayaran`, `Lunas`, `Terlambat` |
| `Tx` | `id, ref, invoiceId, residentId, date, method, amount, status` | `Pending`, `Berhasil`, `Gagal`, `Kedaluwarsa` |
| `Req` | `id, type, residentId, roomId, date, createdAt, note, status, reason?` | `Menunggu`, `Disetujui`, `Ditolak` |
| `Notif` | `id, residentId, title, body, date, read` | boolean `read` |
| `Occ` | `id, residentId, roomId, start, end (nullable)` | — |
| `Activity` | `id, text, date` | — |

**Tipe kamar:** `Ekonomi` (Rp1.200.000), `Standard` (Rp1.600.000), `Deluxe` (Rp2.000.000) — [store.tsx#L39-L51](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx#L39-L51).

**Derivasi status tagihan** — [store.tsx#L34](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx#L34):
```ts
effStatus = (i) => i.status === 'Belum Dibayar' && i.due < TODAY ? 'Terlambat' : i.status
```
`Terlambat` **tidak pernah disimpan** — selalu dihitung. `TODAY = '2026-11-19'` hardcoded ([store.tsx#L3](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx#L3)), dan `CUR = '2026-11'` juga hardcoded ([admin.tsx#L8](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/admin.tsx#L8)). **Implikasi Laravel:** kedua konstanta ini harus diganti `now()` / `Carbon`, bukan diporting apa adanya.

**Seed data:** 11 kamar (101–105 lantai 1, 201–206 lantai 2), 7 penghuni (5 Aktif, 1 Keluar, 1 Calon), 5 notifikasi, 2 permintaan (1 Reservasi Menunggu, 1 Check-out Menunggu), 3 aktivitas.

---

## 2. Arsitektur navigasi

Tidak ada URL. Semua navigasi lewat state `nav = { role, page, residentId, param? }` ([store.tsx#L113](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx#L113)), dengan `go(page, param)` dan `setRole(role)` yang **mereset page ke `dashboard`** ([store.tsx#L134-L136](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx#L134-L136)).

```mermaid
flowchart TD
  R{nav.role}
  R -->|admin| AD[Dashboard]
  R -->|resident| RD[Dashboard]

  AD --> AD1[Data Penghuni]
  AD --> AD2[Data Kamar]
  AD --> AD3[Permintaan]
  AD --> AD4[Tagihan & Pembayaran]

  RD --> RD1[Reservasi Kamar]
  RD --> RD2[Check-in]
  RD --> RD3[Checkout]
  RD --> RD4[Tagihan Saya]
  RD --> RD5[Riwayat Pembayaran]
  RD --> RD6[Notifikasi]

  AD1 -.go rooms/invoices.-> AD2
  AD3 -.go residents.-> AD1
  AD4 -.param f:STATUS / payments.-> AD4
  RD1 -.go checkin.-> RD2
  RD5 -.go invoices.-> RD4
```

**Cross-role flow** (satu-satunya jembatan antar role) — dari Modal Bantuan, [App.tsx#L90](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/App.tsx#L90):
> "Dimas (calon) reservasi, pengelola setujui, check-in, setujui, lalu pengelola buat tagihan."

Terverifikasi di kode: `decideRequest` mengubah `room.status` + `resident.status` ([store.tsx#L232-L253](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx#L232-L253)), sehingga perubahan role Pengelola langsung terlihat oleh role Penghuni pada state yang sama.

---

## 3. Perbedaan Pengelola vs Penghuni

| Dimensi | Pengelola (`admin`) | Penghuni (`resident`) |
|---|---|---|
| Label sidebar | `Kost Management` / `Pengelola` | `Resident Portal` / `Penghuni` |
| Menu | 5 item | 7 item |
| Breadcrumb header | `Beranda / {page}` | Nama properti + nomor kamar + chip `LANTAI n` |
| Identitas kanan atas | `AD` / `Admin Pengelola` / `Super Admin` | Inisial nama / nama asli / `Penghuni {status}` |
| Bell dropdown | "Permintaan menunggu" (5 terbaru, status `Menunggu`) | "Notifikasi terbaru" (5 terbaru, milik sendiri) |
| Badge notif | jumlah semua `reqs` status `Menunggu` | jumlah notif `read === false` milik sendiri |
| Selector tambahan | — | dropdown pilih penghuni demo (filter `status !== 'Keluar'`) |
| Aksi tulis | CRUD kamar, CRUD penghuni, setujui/tolak, buat tagihan, catat tunai | ajukan reservasi/check-in/check-out, bayar online, tandai notif |

Sumber: [App.tsx#L19-L25](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/App.tsx#L19-L25), [#L36](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/App.tsx#L36), [#L65-L66](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/App.tsx#L65-L66), [#L74](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/App.tsx#L74), [#L80-L81](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/App.tsx#L80-L81).

**Catatan penting:** perbedaan role **hanya** di level UI. Tidak ada otorisasi di level data — `admin.tsx` dan `resident.tsx` membaca `data` yang sama dari satu context. Untuk Laravel, pemisahan ini wajib ditegakkan lewat middleware/policy, bukan sekadar view berbeda.

---

## 4. Halaman PENGELOLA

### 4.1 Dashboard — [admin.tsx#L10-L149](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/admin.tsx#L10-L149)

| Elemen | Detail | Aksi |
|---|---|---|
| Select periode | `3 bulan terakhir` / `6 bulan terakhir` / `Tahun 2026` (default `6`) | filter grafik + agregat |
| KPI 1 Total Kamar | hitungan `rooms.length` | klik → `go('rooms')` |
| KPI 2 Kamar Terisi | jumlah + `Okupansi {n}%` | klik → `go('rooms')` |
| KPI 3 Kamar Tersedia | jumlah | klik → `go('rooms')` |
| KPI 4 Penghuni Aktif | jumlah + `{n} calon penghuni` | klik → `go('residents')` |
| Grafik "Pendapatan Terkonfirmasi" | bar chart **custom div**, bukan library. Sumbu Y dalam juta Rupiah, tick 0/25/50/75/100%. Batang bulan berjalan `bg-sage`, bulan lain `#cfd8d0`, bulan masa depan stub abu-abu. Tooltip hover/focus/tap berisi Midtrans, Tunai, jumlah transaksi | hover / klik batang |
| Statistik 3 kolom | Total terkonfirmasi (+pecahan Online/Tunai), November 2026 dengan badge tren ▲/▼ vs Oktober, Rata-rata per bulan | — |
| Card "Tagihan Belum Lunas" | jumlah tagihan + `Outstanding Rp…` + 4 baris status (Lunas, Menunggu Pembayaran, Belum Dibayar, Terlambat) dengan count | baris → `go('invoices', 'f:'+status)` |
| Card properti | foto eksterior, nama, progress bar okupansi | — |
| Tabel "Aktivitas Pembayaran Terbaru" | 4 transaksi `Berhasil` terbaru: Penghuni & Kamar, Tanggal, Nominal, Metode, Aksi | `Detail` → InvoiceDetail |
| Card "Aktivitas Terbaru" | 5 `activities` terbaru | — |

**Aturan pendapatan (penting untuk implementasi):** hanya `tx.status === 'Berhasil'`. Online = `method !== 'Tunai'`, Tunai = `method === 'Tunai'` ([admin.tsx#L26-L28](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/admin.tsx#L26-L28)). Bulan masa depan (`k > CUR`) dikecualikan dari rata-rata.

### 4.2 Data Penghuni — [admin.tsx#L179-L210](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/admin.tsx#L179-L210)

- **Tombol** `Tambah Penghuni` → modal form
- **Pencarian** placeholder `Cari nama, telepon, atau kamar...` (mencocokkan nama + phone + nomor kamar)
- **Filter status**: Semua / Aktif / Calon / Keluar
- **Tabel**: Nama, Kamar, Kontak (telepon + email), Status Hunian, Aksi
- **Aksi per baris**: `Detail`, `Edit`, `Hapus`

**Form Tambah/Edit** — [admin.tsx#L152-L177](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/admin.tsx#L152-L177):

| Field | Validasi (persis) |
|---|---|
| Nama lengkap | `length < 3` → `Nama minimal 3 karakter.` |
| No. telepon | `/^08\d{8,11}$/` → `Gunakan nomor Indonesia, contoh 081234567890.` |
| Email | `/^\S+@\S+\.\S+$/` → `Format email tidak valid.` |
| Kamar (opsional) | hanya kamar `Tersedia`; kosong = calon penghuni |

Saat tambah dengan kamar: kamar jadi `Terisi`, `occ` baru dibuat, notifikasi selamat datang dikirim ([store.tsx#L156-L165](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx#L156-L165)). Saat edit, kamar **tidak** bisa diubah.

**Modal Detail**: Status, Kamar saat ini, Telepon, Email, Terdaftar sejak + tabel Riwayat hunian (Kamar, Masuk, Keluar) + tabel Tagihan (No., Periode, Jumlah, Status).

**Hapus**: diblokir jika penghuni punya tagihan, transaksi, atau riwayat hunian tertutup → `Penghuni memiliki riwayat tagihan/hunian yang harus dipertahankan, sehingga tidak dapat dihapus.` ([store.tsx#L167-L174](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx#L167-L174)). Jika lolos: kamar → `Tersedia`, `occ`/`reqs`/`notifs` dihapus.

### 4.3 Data Kamar — [admin.tsx#L245-L270](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/admin.tsx#L245-L270)

- **4 kartu filter status** (Tersedia / Terisi / Dipesan / Perawatan) berisi count, klik = toggle filter (aktif = hitam)
- **Pencarian** `Cari nomor atau tipe kamar...`; tombol `Reset filter: {status}`
- **Tabel**: Kamar (thumbnail + nomor, klik → preview), Lantai, Tipe, Harga / Bulan, Status, Penghuni, Aksi
- **Aksi**: `Detail` (→ RoomPreview), `Edit`, `Hapus`

**Form Tambah/Edit** — [admin.tsx#L213-L243](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/admin.tsx#L213-L243):

| Field | Validasi |
|---|---|
| Nomor kamar | `/^\d{1,4}$/` + unik → `Nomor kamar berupa angka.` / `Nomor kamar sudah digunakan.` |
| Lantai | `>= 1` → `Lantai minimal 1.` |
| Tipe | select Ekonomi / Standard / Deluxe |
| Harga / bulan | `>= 100000` → `Harga minimal Rp100.000.` |
| Status | **terkunci** jika kamar `Terisi`/`Dipesan`: input disabled bertuliskan `{status} (diubah melalui check-in/check-out)`. Selain itu pilihan hanya `Tersedia` / `Perawatan` |
| Fasilitas | textarea, kosong → `-` |

**RoomPreview** — [rooms.tsx#L57-L65](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/rooms.tsx#L57-L65): galeri 4 foto + fakta kamar + nama penghuni + tombol `Edit Kamar`.

**Hapus**: diblokir jika `Terisi`/`Dipesan` atau punya riwayat tagihan/hunian ([store.tsx#L150-L155](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx#L150-L155)).

### 4.4 Permintaan Penghuni — [admin.tsx#L273-L312](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/admin.tsx#L273-L312)

- **Tabs** dengan counter: `Semua (n)`, `Reservasi (n)`, `Check-in (n)`, `Check-out (n)`
- **Pencarian** nama penghuni
- **Filter status**, default **`Menunggu`** (bukan "Semua")
- **Tabel**: Jenis (+ `Diajukan {tanggal}`), Penghuni (+telepon), Kamar, Tanggal Diminta, Catatan, Status, Aksi
- **Peringatan khusus**: untuk Check-out `Menunggu` dengan tagihan belum lunas → teks tebal `{n} tagihan belum lunas`
- **Aksi**: `Detail`; jika `Menunggu` → `Setujui` + `Tolak`; jika sudah diputuskan → `Lihat penghuni`

**Modal Detail**: thumbnail kamar, tipe, harga/bulan, status kamar, badge status; baris Penghuni, Kontak, Status hunian, Tanggal diminta, Diajukan, Catatan, Tagihan belum lunas; footer `Tolak` / `Setujui`.

**Modal Konfirmasi**: alasan penolakan **wajib**, minimal 3 karakter → `Isi alasan penolakan.` Teks body berubah sesuai jenis (Check-out disetujui → "Kamar akan menjadi tersedia dan riwayat hunian serta pembayaran tetap disimpan.").

### 4.5 Tagihan & Pembayaran — [admin.tsx#L372-L404](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/admin.tsx#L372-L404)

- **4 kartu status** (Belum Dibayar / Menunggu Pembayaran / Lunas / Terlambat) → klik set filter + pindah tab
- **Tabs**: `Daftar Tagihan` / `Transaksi Pembayaran`
- **Header actions**: `Catat Pembayaran Tunai`, `Buat Tagihan`
- **Pencarian** `Cari no. tagihan atau penghuni...` (dipakai kedua tab)
- **Tab Tagihan**: No. Tagihan, Penghuni (+kamar), Periode, Jumlah, Jatuh Tempo, Status, Aksi → `Detail`, `Catat Tunai` (hanya jika belum Lunas)
- **Tab Transaksi**: Tanggal, Ref., No. Tagihan (klik → detail invoice), Penghuni, Metode, Jumlah, Status. Filter tambahan: metode (`Online`/`Tunai`) dan status tx (`Pending`/`Berhasil`/`Gagal`/`Kedaluwarsa`)

**Buat Tagihan** — [admin.tsx#L315-L340](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/admin.tsx#L315-L340):

| Field | Detail |
|---|---|
| Penghuni | `Semua penghuni aktif ({n})` atau satu orang |
| Periode tagihan | `<input type="month">`, default `2026-12` |
| Jatuh tempo | `<input type="date">`, default `2026-12-25`; `< TODAY` → `Jatuh tempo tidak boleh sebelum hari ini.` |

Nominal mengikuti harga kamar masing-masing. Duplikat dilewati (per `residentId + periodKey`). Toast: `{n} tagihan dibuat{, m dilewati (sudah ada)}.` Jika nol dibuat → error `Tagihan periode ini sudah ada untuk penghuni terpilih.`

**Catat Pembayaran Tunai** — [admin.tsx#L342-L370](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/admin.tsx#L342-L370): pilih penghuni → pilih tagihan (hanya belum lunas) → tanggal (max hari ini) → jumlah read-only penuh. Transaksi `Pending` lama otomatis jadi `Kedaluwarsa` ([store.tsx#L191-L199](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx#L191-L199)). **Pembayaran sebagian tidak didukung.**

---

## 5. Halaman PENGHUNI

### 5.1 Dashboard — [resident.tsx#L53-L91](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/resident.tsx#L53-L91)

| Elemen | Detail |
|---|---|
| Judul | `Selamat datang, {nama depan}` |
| Card Informasi Kamar | foto cover, badge status hunian, `Kamar {no}`, `Lantai {n} - Tipe {x}`, chip fasilitas (split koma), baris `Status kamar` |
| State kosong | `Belum ada kamar` + tombol `Lihat Kamar Tersedia` → `reserve` |
| Card Tagihan Bulan Ini | tagihan belum lunas dengan `due` terdekat (fallback: periode terbaru), nominal besar, no + periode, jatuh tempo, tombol `Bayar Sekarang` (jika belum lunas) atau `Lihat Riwayat Pembayaran`, plus `Semua Tagihan` |
| Akses Cepat | 4 tile: Reservasi Kamar, Check-in, Checkout, Notifikasi |
| Notifikasi Terbaru | 3 notif terbaru, klik → `notifs` |

### 5.2 Reservasi Kamar — [resident.tsx#L94-L139](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/resident.tsx#L94-L139)

- **Blocker** (banner beige): sudah punya kamar → `Anda sudah memiliki Kamar {no}. Reservasi baru tersedia setelah check-out.`; masih ada reservasi `Menunggu` → `Anda masih memiliki reservasi yang menunggu persetujuan.`
- **Card properti**: foto eksterior + lounge, `{n} kamar tersedia saat ini (data demo)`
- **Grid kamar**: hanya `status === 'Tersedia'`. Tiap card: cover (hover zoom), badge, nomor, tipe + lantai, harga/bulan, `Lihat Detail`, `Reservasi` (disabled jika blocked)
- **Modal kamar**: `Gallery` (4 foto, thumbnail aktif border sage) + `RoomFacts` (Tipe, Lantai, Harga, Status, Fasilitas) + Formulir Reservasi: `Rencana tanggal masuk` (min hari ini) + `Catatan (opsional)`; footer `Ajukan Reservasi`
- **Validasi tanggal**: `< TODAY` → `Tanggal rencana masuk tidak boleh sebelum hari ini.`
- **Tabel Status Reservasi Saya**: Kamar, Rencana Masuk, Diajukan, Status, Catatan (atau `Alasan: …`). Jika ada yang `Disetujui` dan status masih `Calon` → tombol `Lanjut ke Check-in`

### 5.3 Check-in / Checkout — [resident.tsx#L142-L180](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/resident.tsx#L142-L180)

Satu komponen `RequestPage` dipakai dua kali dengan `type`.

**Syarat eligibility (persis):**
```ts
Check-in : me.status === 'Calon' && !!room && ada reservasi Disetujui
Check-out: me.status === 'Aktif' && !!room
```

Pesan bila tidak memenuhi:
- Check-in saat sudah Aktif → `Anda sudah check-in dan menghuni kamar.`
- Check-in tanpa reservasi disetujui → `Check-in memerlukan reservasi yang sudah disetujui.`
- Check-out bukan penghuni aktif → `Check-out hanya tersedia untuk penghuni aktif.`
- Sudah ada permintaan sejenis `Menunggu` → `Anda sudah memiliki permintaan {type} yang menunggu persetujuan.`

**Form**: tanggal (min hari ini) + catatan; validasi `Tanggal tidak boleh sebelum hari ini.`
**Peringatan Check-out**: `Anda memiliki {n} tagihan belum lunas. Sebaiknya selesaikan sebelum check-out.` — **hanya peringatan, tidak memblokir.**
**Tabel Status Permintaan**: Tanggal, Diajukan, Status (+alasan).

### 5.4 Tagihan Saya — [resident.tsx#L200-L217](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/resident.tsx#L200-L217)

Filter status di header, tabel: No. Tagihan, Periode, Jumlah, Jatuh Tempo, Status, Aksi (`Detail`, `Bayar Sekarang` jika belum lunas).

### 5.5 Riwayat Pembayaran — [resident.tsx#L220-L234](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/resident.tsx#L220-L234)

Filter status tx, tabel: Tanggal, No. Tagihan (klik → InvoiceDetail), Metode, Jumlah, Status. Tombol `Ke Tagihan Saya`.

### 5.6 Notifikasi — [resident.tsx#L183-L197](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/resident.tsx#L183-L197)

- Tombol `Tandai semua dibaca` (disabled jika nol unread)
- Item unread: latar `bg-gray-50` + kotak hitam; read: kotak border abu
- Tombol `Lihat tagihan` muncul jika body notif cocok `/INV-/` → tandai baca + `go('invoices')`
- Tombol `Tandai dibaca` per item

### 5.7 Simulasi Midtrans — [resident.tsx#L20-L50](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/resident.tsx#L20-L50)

**3 langkah:** `method` → `pay` → `done`.

| Langkah | Isi |
|---|---|
| method | Radio: `QRIS`, `Virtual Account BCA`, `GoPay`, `Kartu Kredit`. Tombol `Lanjutkan Pembayaran` (delay 700ms + spinner) |
| pay | Referensi `MTD-…`, metode, badge status; **4 tombol hasil manual**: Berhasil / Pending / Gagal / Kedaluwarsa (delay 900ms) |
| done | Kartu hasil berwarna (sage/beige/abu) + deskripsi + `Lihat Riwayat Pembayaran` |

Jika sudah ada tx `Pending` untuk invoice itu, modal langsung masuk `pay` dan memakai tx yang sama. Disklaimer eksplisit: `Ini simulasi untuk prototipe, bukan integrasi Midtrans yang sebenarnya.`

---

## 6. State machine & aturan bisnis (terverifikasi dari kode)

### 6.1 Permintaan (`decideRequest`) — [store.tsx#L232-L253](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx#L232-L253)

```mermaid
stateDiagram-v2
  [*] --> Menunggu: submitRequest
  Menunggu --> Disetujui: decideRequest(Disetujui)
  Menunggu --> Ditolak: decideRequest(Ditolak, reason)
  Disetujui --> [*]
  Ditolak --> [*]
```

| Jenis | Efek saat `Disetujui` |
|---|---|
| Reservasi | **Guard:** kamar harus `Tersedia`, kalau tidak → `Kamar {no} tidak lagi tersedia.` Lalu kamar → `Dipesan`, `resident.roomId` diisi, status → `Calon` |
| Check-in | Kamar → `Terisi`, resident → `Aktif`, `since = q.date`, `occ` baru dibuat |
| Check-out | Kamar → `Tersedia`, resident → `Keluar`, `roomId = null`, `occ.end = q.date` |

Semua keputusan mengirim notifikasi + mencatat activity.

### 6.2 Pembayaran

```mermaid
stateDiagram-v2
  BelumDibayar: Belum Dibayar
  MenungguPembayaran: Menunggu Pembayaran

  [*] --> BelumDibayar: createInvoices
  BelumDibayar --> MenungguPembayaran: startOnline
  MenungguPembayaran --> Lunas: resolveOnline Berhasil
  MenungguPembayaran --> BelumDibayar: resolveOnline Gagal / Kedaluwarsa
  BelumDibayar --> Lunas: recordCash
  MenungguPembayaran --> Lunas: recordCash
  BelumDibayar --> Terlambat: due lewat (derivasi)
```

`Terlambat` hanya derivasi baca, tidak pernah jadi status tersimpan. Ref transaksi: `MTD-{no}-{3 char}` untuk online, `CSH-{no}` untuk tunai.

### 6.3 Guard yang harus dipertahankan di Laravel

| Guard | Lokasi |
|---|---|
| Hapus kamar ditolak bila `Terisi`/`Dipesan` | [store.tsx#L152](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx#L152) |
| Hapus kamar ditolak bila ada riwayat tagihan/hunian | [store.tsx#L153](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx#L153) |
| Hapus penghuni ditolak bila ada riwayat | [store.tsx#L169-L170](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx#L169-L170) |
| Reservasi disetujui butuh kamar `Tersedia` | [store.tsx#L238](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx#L238) |
| Tagihan duplikat per `residentId+periodKey` dilewati | [store.tsx#L180](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/store.tsx#L180) |
| Reservasi diblokir bila sudah punya kamar / ada reservasi pending | [resident.tsx#L101](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/resident.tsx#L101) |
| Check-in butuh reservasi `Disetujui` | [resident.tsx#L151-L152](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/resident.tsx#L151-L152) |
| Alasan penolakan minimal 3 karakter | [admin.tsx#L284](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/admin.tsx#L284) |
| Jatuh tempo tidak boleh lampau | [admin.tsx#L326](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/admin.tsx#L326) |

> [!WARNING]
> Semua guard di atas hidup **hanya di klien**. Tidak ada satu pun yang ditegakkan server-side karena tidak ada server. Saat implementasi Laravel, setiap guard wajib diduplikasi sebagai validasi request + constraint/transaksi DB, jika tidak integritas data bisa dilanggar lewat request langsung.

---

## 7. Design system (angka pasti)

Sumber: [index.css#L4-L29](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/index.css#L4-L29).

### 7.1 Palet

| Token | Hex | Pemakaian |
|---|---|---|
| `black` / `ink` | `#202522` | teks utama, tombol primary, sidebar aktif |
| `paper` | `#f5f6f3` | background halaman |
| `sage` | `#809482` | aksen, batang grafik bulan aktif, focus ring, border tab aktif |
| `sage-soft` | `#e4ebe4` | badge positif, avatar bg, hover ikon |
| `sage-deep` | `#3d5243` | teks badge positif |
| `beige` | `#e7e2d8` | badge warning, banner peringatan |
| `line` | `#e5e8e4` | garis (alias gray-300) |
| `muted` | `#707873` | teks sekunder (alias gray-500) |

Skala abu **di-remap ke warm gray** (bukan Tailwind default netral):

```
gray-50  #f9faf8   gray-100 #f1f2ef   gray-200 #e9ece8   gray-300 #e5e8e4
gray-400 #c4cac4   gray-500 #707873   gray-600 #5d655f   gray-700 #3f4642
gray-800 #2c322e
```

Warna di luar token (hardcoded): `#5c533f` (teks badge beige), `#8a3b2e` (teks error form), `#a9b8aa` / `#cfd8d0` (batang grafik), `#d9b8b0` (border toast error).

### 7.2 Typography

- **Satu font untuk semua:** `Plus Jakarta Sans`, weight 400/500/600/700, via Google Fonts. `--font-mono` **juga** di-set ke Plus Jakarta Sans ([index.css#L6](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/index.css#L6)) — jadi angka tagihan terlihat tabular, bukan monospace asli.
- `body { font-variant-numeric: tabular-nums; -webkit-font-smoothing: antialiased }`
- Skala: `text-[11px]` (meta/label), `text-xs` (12), `text-sm` (14), `text-base`, `text-lg` (18), `text-xl`, `text-2xl` (24), `text-3xl` (30)
- Heading: `font-semibold tracking-tight`
- Label mikro: `text-[11px] font-semibold uppercase tracking-[0.08em]` (konstanta `mono`, [ui.tsx#L33](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/ui.tsx#L33))

### 7.3 Shape, spacing, elevation

| Elemen | Nilai |
|---|---|
| Card | `rounded-xl` (12px) + `border border-gray-300` + `bg-white`, **tanpa shadow** default |
| Modal | `rounded-t-2xl` mobile / `sm:rounded-2xl`, `max-h-[92vh]`, `shadow-xl` |
| Tombol | `rounded-lg` (8px), `min-h-10` (40px) / `min-h-8` (32px) untuk `sm` |
| Input | `rounded-lg`, `px-3 py-2.5`, `focus:ring-2 ring-sage/25` |
| Badge | `rounded-full`, `text-[11px]`, dot 6px `bg-current opacity-70` |
| Thumbnail kamar | `rounded-md border border-gray-300` |
| Sidebar | `w-64` (256px), `border-r` |
| Konten | `max-w-6xl` (1152px), padding `px-4 py-6` → `sm:px-8 sm:py-8` |
| Grid KPI | `grid-cols-2` → `xl:grid-cols-4`, `gap-4` |
| Gap section | `gap-5` / `mt-5` |

### 7.4 Ikon

**Bukan library.** 22 path SVG inline, `viewBox 0 0 24 24`, `stroke="currentColor"`, `strokeWidth="1.7"`, `linecap/linejoin round` ([ui.tsx#L4-L31](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/ui.tsx#L4-L31)):

`dashboard, users, door, invoice, bell, help, search, plus, edit, trash, close, menu, calendar, check, card, login, logout, building, bed, chev, cash, history, eye`

Ukuran default 18px; 16 di tombol; 14 di tombol `sm`; 13 di MethodTag; 15 di SearchBox; 17 di sidebar.

### 7.5 Motion

- `rise`: `opacity 0→1` + `translateY(6px)→0`, `.25s ease-out both` — dipakai di header halaman, grid KPI, toast, modal, tooltip grafik
- `spin`: `.8s linear infinite` — spinner tombol loading
- Tombol: `active:scale-[0.98]`, transisi warna
- Kartu kamar: `group-hover:scale-[1.03]` pada gambar, `duration-300`

### 7.6 Aksesibilitas yang sudah ada

- `aria-current="page"` pada item sidebar aktif
- `aria-label` pada tombol ikon (Notifikasi, Tutup, Buka menu, Ganti peran, Pilih penghuni demo, filter select)
- `aria-expanded` pada tombol bell
- `role="dialog"` + `aria-label` pada modal
- `role="img"` + `aria-label` pada grafik
- `role="radiogroup"` pada pilihan metode bayar
- `aria-live="polite"` pada container toast
- `:focus-visible { outline: 2px solid sage; outline-offset: 2px }`
- Modal tutup via `Escape` dan klik backdrop
- `.figma/make/site.json`: `addBypassLinks: false` — **tidak ada skip-link**

---

## 8. Komponen bersama (reusable)

| Komponen | Fungsi | Catatan untuk Laravel |
|---|---|---|
| `Icon` | render path SVG dari map | jadikan Blade component `<x-icon name="…">` |
| `Btn` | 4 varian × 2 ukuran, state loading | `<x-button variant size loading>` |
| `Badge` | status → warna via `badgeMap` | satu mapping terpusat; **13 status** terdaftar |
| `MethodTag` | bedakan Tunai vs Midtrans + sub-label | komponen khusus, dipakai di 4 tempat |
| `Modal` | bottom-sheet mobile, centered desktop, Esc, backdrop | butuh JS; pertimbangkan Alpine.js |
| `Confirm` | modal konfirmasi dengan Batal/aksi | — |
| `Field` | label + pesan error | `<x-field label error>` |
| `Card` | container standar | `<x-card>` |
| `PageHead` | judul + subjudul + slot aksi | `<x-page-head>` |
| `Table` | tabel + header mono + empty state | `<x-table head>` |
| `SearchBox` | input dengan ikon kiri | — |
| `Tabs` | underline tab | — |
| `Toasts` | notifikasi pojok kanan atas, auto-dismiss 4s | butuh session flash + Alpine |
| `InvoiceDetail` | detail tagihan dipakai **admin dan penghuni** | satu view, dua konteks tombol |
| `Gallery` / `RoomFacts` / `RoomPreview` / `RoomThumb` | komponen kamar | — |

---

## 9. Perbandingan dengan SRS

**SRS tidak ditemukan di workspace.**

Bukti pencarian (semua `*.md`, `*.docx`, `*.pdf` di luar `vendor` dan `node_modules`):

| File | Ukuran | Isi |
|---|---|---|
| `README.md` (root) | 3.700 B | README bawaan Laravel, tidak menyebut SRS/Nestora/Figma |
| `Nestora-Figma-Make-Reference/…/AGENTS.md` | 2.496 B | Panduan struktur project Figma Make |
| `Nestora-Figma-Make-Reference/…/CLAUDE.md` | 11 B | Stub |
| `Nestora-Figma-Make-Reference/…/.figma/README.md` | 664 B | Penjelasan direktori `.figma` |

Tidak ada folder `docs/` (`Test-Path` → `False`).

> [!IMPORTANT]
> Perbandingan prototype vs SRS **belum dapat dilakukan**. Tidak ada asumsi yang dibuat tentang isi SRS. Audit ini murni deskriptif terhadap source prototype. Jika SRS tersedia nanti, tabel §10 bisa langsung dipakai sebagai kolom "prototype" untuk gap analysis.

---

## 10. Fitur: berfungsi vs tidak ada

### 10.1 Berfungsi penuh (dalam memori sesi)

Semua item di §4, §5, §6. Ringkasnya: CRUD kamar & penghuni dengan validasi, pengajuan & persetujuan reservasi/check-in/check-out, pembuatan tagihan massal per periode, pencatatan tunai, simulasi pembayaran online 4 metode, notifikasi in-app, pencarian & filter di 6 halaman, dashboard dengan grafik & KPI.

### 10.2 Hanya tampilan / simulasi (bukan fungsional nyata)

| Item | Alasan |
|---|---|
| Pembayaran online | Tidak ada Midtrans. Hasil transaksi **dipilih manual** oleh pengguna lewat 4 tombol (Berhasil/Pending/Gagal/Kedaluwarsa). Delay 700/900ms hanya `setTimeout` |
| Foto kamar | 4 file asset diputar bergilir per nomor kamar ([rooms.tsx#L16-L19](file:///F:/laragon/www/Nestora/Nestora-Figma-Make-Reference/Nestora-Figma-Make-Reference/src/rooms.tsx#L16-L19)), bukan foto kamar sebenarnya. Disklaimer: `Foto ilustrasi contoh kamar; kondisi sebenarnya dapat berbeda.` |
| Data awal | Seed statis, disklaimer footer: `seluruh data adalah contoh demo, bukan fakta bisnis` |
| Grafik pendapatan | `<div>` ber-`height` persen, bukan library chart. Tidak ada export, tidak ada zoom |
| Nama properti | Hardcoded `Kost Putri Melati 01` di 4 tempat. Tidak ada entitas properti |
| Switch role | Toggle demo, bukan login. Tidak ada user/password/session |

### 10.3 Tidak ada sama sekali (gap untuk implementasi)

| Gap | Dampak |
|---|---|
| **Autentikasi & otorisasi** | Tidak ada login, register, reset password, role guard, policy |
| **Routing URL** | Tidak ada deep link, tidak ada bookmark, tidak ada refresh-safe state |
| **Persistensi** | Reload = reset. Tidak ada DB, localStorage, atau API |
| **Pagination** | Semua tabel render seluruh baris |
| **Export** | Tidak ada PDF/Excel/cetak untuk tagihan atau laporan |
| **Upload file** | Tidak ada upload foto kamar, bukti bayar, atau dokumen |
| **Manajemen pengguna** | Tidak ada halaman untuk mengelola akun admin |
| **Pengaturan** | Tidak ada halaman setting properti, harga, atau template notifikasi |
| **Tiket keluhan/maintenance** | `Req` hanya Reservasi/Check-in/Check-out. Tidak ada kategori perbaikan/kerusakan |
| **Deposit / uang jaminan** | Tidak ada |
| **Pembayaran sebagian / cicilan** | Ditolak eksplisit: `Pembayaran sebagian tidak didukung.` |
| **Pembatalan / void tagihan** | Tidak ada |
| **Refund** | Tidak ada |
| **Denda keterlambatan** | `Terlambat` hanya label, tidak menambah nominal |
| **Dokumen kontrak sewa** | Tidak ada |
| **Multi-properti** | Satu properti hardcoded |
| **Laporan keuangan formal** | Hanya dashboard agregat, tidak ada laporan periodik |
| **Audit log lengkap** | `Activity` hanya teks bebas, 3 field, tanpa aktor |
| **Notifikasi email/WhatsApp** | Semua notif in-app saja |
| **Reminder otomatis** | Notif dibuat inline saat aksi, tidak ada scheduler |
| **Edit profil penghuni** | Penghuni tidak bisa ubah data sendiri |
| **Ganti password** | Tidak ada |
| **Pencarian global** | Tidak ada |
| **Dark mode** | Tidak ada (hanya light) |
| **i18n** | Teks Indonesia hardcoded, tidak ada mekanisme terjemahan |

---

## 11. Catatan implementasi Laravel

1. **Sumber kebenaran skema** = §1. Delapan entitas itu cukup untuk memetakan ke tabel; `Occ` (occupancy) wajib dipertahankan terpisah dari `Resident` karena menyimpan riwayat hunian multi-periode.
2. **`Terlambat` jangan disimpan sebagai kolom** — hitung di query/accessor, konsisten dengan `effStatus`.
3. **`TODAY` dan `CUR`** di prototype adalah konstanta demo. Di Laravel pakai `now()`; semua perbandingan tanggal di §6 harus jadi perbandingan Carbon.
4. **Guard §6.3 wajib server-side.** Di klien semua guard bisa dilewati.
5. **Nomor invoice** dibuat `INV-2026-{seq 3 digit}` dengan `max+1`. Di Laravel gunakan sequence/DB lock agar tidak balapan.
6. **`decideRequest` mengubah 3 tabel sekaligus** (room, resident, occ/req). Bungkus dalam DB transaction.
7. **Simulasi Midtrans** sebaiknya tetap dipisah sebagai service sendiri agar mudah diganti gateway nyata nanti; jangan dicampur ke controller tagihan.
8. **Design token §7.1** bisa langsung jadi CSS variable atau config Tailwind, mengingat Laravel 13 + Bootstrap: palet sage/beige/paper tidak ada di Bootstrap default, jadi butuh override variable Bootstrap atau utility layer sendiri.

---

## 12. Yang tidak dapat diverifikasi

| Item | Alasan |
|---|---|
| Tampilan visual aktual | Hanya kode yang dibaca; tidak ada screenshot prototype yang diambil |
| Perilaku runtime di browser | Tidak dijalankan; semua kesimpulan dari pembacaan kode |
| Isi SRS | Tidak ada di workspace |
| Kesetaraan dengan file Figma Make asli | Export bisa berbeda dari versi live di Figma; tidak dibandingkan |
| `vite.config.ts` (15.561 B) | Tidak dibaca detail; hanya `package.json` + `AGENTS.md` yang mengonfirmasi plugin React/Tailwind |
| Riwayat perubahan prototype | Tidak ada git history yang diperiksa di folder reference |
