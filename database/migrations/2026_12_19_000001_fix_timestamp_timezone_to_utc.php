<?php

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Koreksi timestamp lama yang terlanjur disimpan dalam WIB (+7 jam) agar
 * tersimpan sebagai UTC. created_at/updated_at tidak disentuh.
 */
return new class extends Migration
{
    private const SELISIH_JAM = 7;

    public function up(): void
    {
        DB::transaction(function (): void {
            DB::table('notifikasi')
                ->whereNotNull('tgl_kirim')
                ->update(['tgl_kirim' => $this->geser('tgl_kirim', -self::SELISIH_JAM)]);

            DB::table('detail_pemesanan')
                ->whereNotNull('tgl_verifikasi_checkin')
                ->update(['tgl_verifikasi_checkin' => $this->geser('tgl_verifikasi_checkin', -self::SELISIH_JAM)]);

            DB::table('detail_pemesanan')
                ->whereNotNull('tgl_verifikasi_checkout')
                ->update(['tgl_verifikasi_checkout' => $this->geser('tgl_verifikasi_checkout', -self::SELISIH_JAM)]);
        });
    }

    public function down(): void
    {
        throw new LogicException('Migration koreksi timezone tidak dapat di-rollback otomatis.');
    }

    private function geser(string $kolom, int $jam): Expression
    {
        $driver = DB::getDriverName();
        $abs = abs($jam);
        $arah = $jam < 0 ? '-' : '+';

        if ($driver === 'sqlite') {
            return DB::raw("datetime(\"$kolom\", '{$arah}$abs hours')");
        }

        if ($driver === 'pgsql') {
            return DB::raw("$kolom + interval '{$arah}$abs hours'");
        }

        return DB::raw("DATE_ADD(`$kolom`, INTERVAL {$arah}$abs HOUR)");
    }
};
