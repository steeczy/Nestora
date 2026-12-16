<?php

namespace App\Http\Controllers;

use App\Services\LaporanKeuanganService;
use App\Services\MonitoringTagihanService;
use App\Services\PemesananService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Dashboard Pengelola Kost: monitoring tagihan (NST-012) dan grafik pendapatan (NST-017).
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly MonitoringTagihanService $monitoringTagihanService,
        private readonly LaporanKeuanganService $laporanKeuanganService,
    ) {}

    public function index(Request $request): View|Response
    {
        $dataMonitoring = $this->monitoringTagihanService->dataDashboard();
        $tahunDefault = CarbonImmutable::now(PemesananService::ZONA_WAKTU)->year;
        $tahunMentah = $request->query('tahun');

        if (! $request->query->has('tahun')) {
            $tahun = $tahunDefault;
        } else {
            $validator = Validator::make(
                ['tahun' => $tahunMentah],
                ['tahun' => ['required', 'integer', 'min:'.LaporanKeuanganService::TAHUN_MIN, 'max:'.LaporanKeuanganService::TAHUN_MAKS]],
                [
                    'tahun.required' => 'Tahun harus berupa angka antara '.LaporanKeuanganService::TAHUN_MIN.' dan '.LaporanKeuanganService::TAHUN_MAKS.'.',
                    'tahun.integer' => 'Tahun harus berupa angka bulat, misalnya 2026.',
                    'tahun.min' => 'Tahun harus di antara '.LaporanKeuanganService::TAHUN_MIN.' dan '.LaporanKeuanganService::TAHUN_MAKS.'.',
                    'tahun.max' => 'Tahun harus di antara '.LaporanKeuanganService::TAHUN_MIN.' dan '.LaporanKeuanganService::TAHUN_MAKS.'.',
                ]
            );

            if ($validator->fails()) {
                return response()->view('pengelola.dashboard', array_merge($dataMonitoring, [
                    'tahun' => is_string($tahunMentah) ? $tahunMentah : '',
                    'tahunDefault' => $tahunDefault,
                    'grafik' => null,
                    'pesanValidasi' => $validator->errors()->first('tahun'),
                ]), 422);
            }

            $tahun = (int) trim((string) $tahunMentah);
        }

        return view('pengelola.dashboard', array_merge($dataMonitoring, [
            'tahun' => $tahun,
            'tahunDefault' => $tahunDefault,
            'grafik' => $this->laporanKeuanganService->pendapatanBulanan($tahun),
            'pesanValidasi' => null,
        ]));
    }
}
