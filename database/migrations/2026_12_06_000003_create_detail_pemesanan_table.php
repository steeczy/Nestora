<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel detail_pemesanan (NST-004, ERD SRS §4.5.1).
 *
 * harga_satuan adalah snapshot tarif kamar saat pemesanan dibuat.
 * status_sewa terpisah dari status_pemesanan: siklus hunian (dipesan, aktif,
 * selesai) tidak boleh dicampur dengan siklus keputusan (menunggu, disetujui,
 * ditolak).
 *
 * status_sewa sengaja nullable tanpa default: selama pengajuan masih Menunggu
 * atau sudah Ditolak, belum ada masa sewa sehingga nilainya NULL.
 *
 * id_kamar memakai restrictOnDelete agar riwayat pemesanan tidak pernah
 * kehilangan kamar yang dirujuknya; penghapusan kamar harus ditolak di
 * aplikasi (KamarController) sebelum menyentuh database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detail_pemesanan', function (Blueprint $table) {
            $table->id('id_detail');
            $table->foreignId('id_pemesanan')->constrained('pemesanan', 'id_pemesanan')->cascadeOnDelete();
            $table->foreignId('id_kamar')->constrained('kamar', 'id_kamar')->restrictOnDelete();
            $table->string('jenis_sewa', 20);
            $table->date('tgl_checkin');
            $table->date('tgl_checkout');
            $table->unsignedSmallInteger('jumlah_periode');
            $table->decimal('harga_satuan', 12, 2);
            $table->decimal('subtotal', 20, 2);
            $table->string('status_sewa', 20)->nullable();
            $table->timestamps();

            // Membantu query overlap ketersediaan per kamar.
            $table->index(['id_kamar', 'tgl_checkin', 'tgl_checkout']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detail_pemesanan');
    }
};
