<?php

namespace App\Console\Commands;

use App\Services\PengingatTagihanService;
use Illuminate\Console\Command;

/**
 * Pengiriman pengingat tagihan H-3, H-1, dan terlambat secara otomatis.
 */
class KirimPengingatTagihanCommand extends Command
{
    protected $signature = 'tagihan:kirim-pengingat';

    protected $description = 'Kirim pengingat tagihan H-3, H-1, dan tagihan terlambat';

    public function handle(PengingatTagihanService $pengingatTagihanService): int
    {
        $hasil = $pengingatTagihanService->kirimPengingat();

        $this->info(
            "Pengingat tagihan selesai: {$hasil['dikirim']} dikirim, "
            ."{$hasil['dilewati']} dilewati, {$hasil['gagal']} gagal."
        );

        return $hasil['gagal'] > 0
            ? self::FAILURE
            : self::SUCCESS;
    }
}
