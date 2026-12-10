<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel token aktivasi akun penghuni (AD11, FR-05f).
 *
 * id_user UNIQUE: satu akun hanya memiliki satu record token aktivasi aktif.
 * Penerbitan ulang mengganti token_hash dan expires_at pada record yang sama,
 * sehingga tautan lama otomatis tidak berlaku.
 *
 * token_hash menyimpan SHA-256 dari token mentah. Token mentah tidak pernah
 * disimpan agar kebocoran database tidak membuka tautan aktivasi.
 * used_at menandai token sekali pakai telah dikonsumsi; baris tidak dihapus
 * agar jejak penggunaan tetap dapat ditelusuri.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aktivasi_akun', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_user')->unique()->constrained('users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aktivasi_akun');
    }
};
