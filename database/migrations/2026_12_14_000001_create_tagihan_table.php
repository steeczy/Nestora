<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tagihan', function (Blueprint $table): void {
            $table->id('id_tagihan');

            $table->foreignId('id_detail')
                ->constrained('detail_pemesanan', 'id_detail')
                ->restrictOnDelete();

            $table->date('tgl_tagihan');
            $table->date('periode_tagihan');
            $table->decimal('nominal_tagihan', 20, 2);
            $table->date('jatuh_tempo');
            $table->string('status_tagihan', 20)->index();

            $table->timestamps();

            $table->unique(['id_detail', 'periode_tagihan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagihan');
    }
};