<?php

use App\Console\Commands\BuatTagihanOtomatisCommand;
use App\Console\Commands\KirimPengingatTagihanCommand;
use App\Console\Commands\PerbaruiStatusTagihanCommand;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(PerbaruiStatusTagihanCommand::class)
    ->dailyAt('00:05')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

Schedule::command(BuatTagihanOtomatisCommand::class)
    ->dailyAt('00:10')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

Schedule::command(KirimPengingatTagihanCommand::class)
    ->dailyAt('00:15')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();
