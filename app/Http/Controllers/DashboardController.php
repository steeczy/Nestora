<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * Dashboard Pengelola Kost.
 *
 * Tahap 1 hanya menyediakan kerangka: isi ringkasan (FR-12, FR-17) menyusul
 * pada tahap tagihan dan grafik pendapatan.
 */
class DashboardController extends Controller
{
    public function index(): View
    {
        return view('pengelola.dashboard');
    }
}
