<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel pembayaran tagihan sewa (NST-009).
 *
 * Satu tagihan dapat memiliki banyak transaksi pembayaran (bertahap). Hanya
 * baris berstatus transaksi 'berhasil' yang mengurangi sisa tagihan.
 *
 * order_id nullable + unique disiapkan untuk pembayaran online (NST-010);
 * pembayaran tunai membiarkannya NULL. restrictOnDelete menjaga riwayat
 * pembayaran terhadap penghapusan tagihan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pembayaran', function (Blueprint $table): void {
            $table->id('id_pembayaran');

            $table->foreignId('id_tagihan')
                ->constrained('tagihan', 'id_tagihan')
                ->restrictOnDelete();

            $table->date('tgl_bayar');
            $table->decimal('jumlah_bayar', 20, 2);
            $table->string('metode', 20);
            $table->string('bukti_bayar', 255)->nullable();
            $table->string('status_transaksi', 20);
            $table->string('order_id', 100)->nullable()->unique();

            $table->timestamps();

            $table->index(['id_tagihan', 'status_transaksi']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pembayaran');
    }
};
