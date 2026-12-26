<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('persetujuan_whatsapp')->default(false)->after('no_hp');
            $table->timestamp('persetujuan_whatsapp_at')->nullable()->after('persetujuan_whatsapp');
            $table->timestamp('persetujuan_whatsapp_dicabut_at')->nullable()->after('persetujuan_whatsapp_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'persetujuan_whatsapp',
                'persetujuan_whatsapp_at',
                'persetujuan_whatsapp_dicabut_at',
            ]);
        });
    }
};
