<?php

namespace App\Console\Commands;

use App\Services\TagihanService;
use Illuminate\Console\Command;

/**
 * Pembuatan tagihan otomatis untuk masa sewa aktif pada periode berjalan.
 */
class BuatTagihanOtomatisCommand extends Command
{
    protected $signature = 'tagihan:buat-otomatis';

    protected $description = 'Buat tagihan otomatis untuk masa sewa aktif pada periode berjalan';

    public function handle(TagihanService $tagihanService): int
    {
        $hasil = $tagihanService->buatTagihanPeriodeIni();

        $this->info(
            "Pembuatan tagihan selesai: {$hasil['dibuat']} tagihan dibuat, "
            ."{$hasil['dilewati']} tagihan dilewati."
        );

        return self::SUCCESS;
    }
}
