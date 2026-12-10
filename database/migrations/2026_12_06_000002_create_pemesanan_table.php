<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel pemesanan (NST-004, ERD SRS §4.5.1).
 *
 * id_user nullable: Calon Penghuni dapat mengajukan pemesanan tanpa akun.
 * total_harga disimpan sebagai hasil hitung server, bukan input pengguna.
 * Nilai default kolom hanya jaring pengaman tingkat DB; service tetap wajib
 * menetapkan status_pemesanan dan total_harga secara eksplisit.
 * alasan_penolakan adalah perluasan dari ERD awal — dibutuhkan agar keputusan
 * penolakan Pengelola dapat ditelusuri kembali.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pemesanan', function (Blueprint $table) {
            $table->id('id_pemesanan');
            $table->foreignId('id_user')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nama_pemesan', 100);
            $table->string('email_pemesan', 150);
            $table->string('no_hp_pemesan', 20);
            $table->date('tgl_pemesanan');
            $table->string('status_pemesanan', 20)->default('menunggu');
            $table->decimal('total_harga', 20, 2)->default(0);
            $table->text('alasan_penolakan')->nullable();
            $table->timestamps();

            $table->index(['status_pemesanan', 'tgl_pemesanan']);
            $table->index('email_pemesan');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pemesanan');
    }
};
