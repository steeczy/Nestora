<?php

namespace App\Providers;

use App\Models\Notifikasi;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('layouts.app', function ($view): void {
            if (array_key_exists('jumlahNotifikasiBelumDibaca', $view->getData())) {
                return;
            }

            $user = Auth::user();

            $jumlah = $user === null
                ? 0
                : Notifikasi::query()
                    ->where('id_user', $user->getKey())
                    ->where('sudah_dibaca', false)
                    ->count();

            $view->with('jumlahNotifikasiBelumDibaca', $jumlah);
        });
    }
}
