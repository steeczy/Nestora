<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom pengajuan dan verifikasi check-in/check-out per detail pemesanan
 * (NST-006, FR-06/FR-07, keputusan desain N-2).
 *
 * Aditif: hanya menambah kolom nullable sehingga data lama tetap valid.
 * Status disimpan sebagai varchar(20) dan dipetakan ke enum StatusPengajuan
 * di model, bukan native ENUM database.
 */
return new class extends Migration
{
    /**
     * @var list<string>
     */
    private const KOLOM = [
        'status_pengajuan_checkin',
        'tgl_pengajuan_checkin',
        'tgl_verifikasi_checkin',
        'alasan_penolakan_checkin',
        'status_pengajuan_checkout',
        'tgl_pengajuan_checkout',
        'tgl_verifikasi_checkout',
        'alasan_penolakan_checkout',
    ];

    public function up(): void
    {
        Schema::table('detail_pemesanan', function (Blueprint $table) {
            $table->string('status_pengajuan_checkin', 20)->nullable();
            $table->date('tgl_pengajuan_checkin')->nullable();
            $table->dateTime('tgl_verifikasi_checkin')->nullable();
            $table->text('alasan_penolakan_checkin')->nullable();

            $table->string('status_pengajuan_checkout', 20)->nullable();
            $table->date('tgl_pengajuan_checkout')->nullable();
            $table->dateTime('tgl_verifikasi_checkout')->nullable();
            $table->text('alasan_penolakan_checkout')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('detail_pemesanan', function (Blueprint $table) {
            $table->dropColumn(self::KOLOM);
        });
    }
};
