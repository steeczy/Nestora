<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menambahkan foreign key notifikasi.id_tagihan → tagihan.id_tagihan (NST-016).
 * Nullable + nullOnDelete: notifikasi historis tetap ada bila tagihan dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifikasi', function (Blueprint $table): void {
            $table->foreign('id_tagihan')
                ->references('id_tagihan')
                ->on('tagihan')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('notifikasi', function (Blueprint $table): void {
            $table->dropForeign(['id_tagihan']);
        });
    }
};
