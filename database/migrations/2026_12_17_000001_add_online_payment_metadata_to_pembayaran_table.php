<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fondasi pembayaran online (NST-010 Fase 0).
 *
 * tgl_bayar dibuat nullable agar transaksi online berstatus pending dapat
 * disimpan sebelum dana benar-benar diterima. Kolom metadata Midtrans bersifat
 * nullable dan tidak menyimpan kredensial atau token.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pembayaran', function (Blueprint $table): void {
            $table->date('tgl_bayar')->nullable()->change();
        });

        Schema::table('pembayaran', function (Blueprint $table): void {
            $table->string('status_midtrans', 30)->nullable()->after('status_transaksi');
            $table->string('midtrans_transaction_id', 100)->nullable()->unique()->after('status_midtrans');
            $table->string('payment_type', 50)->nullable()->after('midtrans_transaction_id');
            $table->string('fraud_status', 20)->nullable()->after('payment_type');
        });
    }

    public function down(): void
    {
        Schema::table('pembayaran', function (Blueprint $table): void {
            $table->dropUnique(['midtrans_transaction_id']);
            $table->dropColumn([
                'status_midtrans',
                'midtrans_transaction_id',
                'payment_type',
                'fraud_status',
            ]);
        });

        Schema::table('pembayaran', function (Blueprint $table): void {
            $table->date('tgl_bayar')->nullable(false)->change();
        });
    }
};
