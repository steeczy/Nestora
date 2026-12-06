<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kamar', function (Blueprint $table) {
            $table->id('id_kamar');
            $table->string('no_kamar', 20)->unique();
            $table->string('tipe', 50);
            $table->text('fasilitas')->nullable();
            $table->unsignedSmallInteger('kapasitas');
            $table->decimal('harga_harian', 12, 2)->nullable();
            $table->decimal('harga_mingguan', 12, 2)->nullable();
            $table->decimal('harga_bulanan', 12, 2)->nullable();
            $table->string('status_kamar', 20)->default('kosong');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kamar');
    }
};
