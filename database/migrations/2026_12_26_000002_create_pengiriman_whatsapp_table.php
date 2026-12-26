<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengiriman_whatsapp', function (Blueprint $table): void {
            $table->id('id_pengiriman');

            $table->foreignId('id_tagihan')
                ->nullable()
                ->constrained('tagihan', 'id_tagihan')
                ->nullOnDelete();

            $table->foreignId('id_user')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('jenis', 50);
            // Disimpan terenkripsi oleh cast model (encrypted).
            $table->text('target')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('provider_message_id', 100)->nullable()->index();
            $table->string('provider_request_id', 100)->nullable();
            $table->json('respons')->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamp('terakhir_dicoba_at')->nullable();
            $table->timestamps();

            $table->unique(['id_tagihan', 'jenis']);
            $table->index(['status', 'terakhir_dicoba_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengiriman_whatsapp');
    }
};
