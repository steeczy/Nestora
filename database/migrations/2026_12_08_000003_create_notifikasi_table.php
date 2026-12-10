<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel notifikasi dalam sistem (NST-006, entitas Notifikasi SRS §4.5.1).
 *
 * id_tagihan sengaja nullable tanpa foreign key: tabel tagihan baru dibuat pada
 * NST-008, dan foreign key-nya ditambahkan saat itu. Tidak ada tabel tagihan
 * placeholder agar schema tidak mengklaim sesuatu yang belum ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifikasi', function (Blueprint $table) {
            $table->id('id_notifikasi');
            $table->foreignId('id_user')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('id_tagihan')->nullable();
            $table->string('jenis', 50);
            $table->text('pesan');
            $table->dateTime('tgl_kirim');
            $table->boolean('sudah_dibaca')->default(false);
            $table->string('kanal', 20)->default('dalam_sistem');
            $table->string('status_pengiriman', 20)->default('terkirim');
            $table->timestamps();

            $table->index(['id_user', 'sudah_dibaca']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifikasi');
    }
};
