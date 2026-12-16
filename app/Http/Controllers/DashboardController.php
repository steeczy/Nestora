<?php

namespace App\Http\Controllers;

use App\Services\MonitoringTagihanService;
use Illuminate\View\View;

/**
 * Dashboard Pengelola Kost: ringkasan dan monitoring tagihan (NST-012).
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly MonitoringTagihanService $monitoringTagihanService,
    ) {}

    public function index(): View
    {
        return view('pengelola.dashboard', $this->monitoringTagihanService->dataDashboard());
    }
}
