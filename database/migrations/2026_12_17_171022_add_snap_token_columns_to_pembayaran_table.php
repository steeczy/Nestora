<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pembayaran', function (Blueprint $table): void {
            $table->string('snap_token', 255)
                ->nullable()
                ->after('order_id');

            $table->timestamp('snap_token_expires_at')
                ->nullable()
                ->after('snap_token');
        });
    }

    public function down(): void
    {
        Schema::table('pembayaran', function (Blueprint $table): void {
            $table->dropColumn([
                'snap_token',
                'snap_token_expires_at',
            ]);
        });
    }
};