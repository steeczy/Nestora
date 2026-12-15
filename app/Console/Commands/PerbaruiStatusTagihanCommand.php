<?php

namespace App\Console\Commands;

use App\Services\StatusTagihanService;
use Illuminate\Console\Command;

/**
 * Pembaruan status seluruh tagihan secara otomatis maupun manual via Artisan (NST-011).
 */
class PerbaruiStatusTagihanCommand extends Command
{
    protected $signature = 'tagihan:perbarui-status';

    protected $description = 'Perbarui status seluruh tagihan berdasarkan pembayaran berhasil dan jatuh tempo';

    public function handle(StatusTagihanService $statusTagihanService): int
    {
        $hasil = $statusTagihanService->perbaruiSemua();

        $this->info(
            "Pemeriksaan selesai: {$hasil['diperiksa']} tagihan diperiksa, "
            ."{$hasil['diperbarui']} tagihan diperbarui."
        );

        return self::SUCCESS;
    }
}
