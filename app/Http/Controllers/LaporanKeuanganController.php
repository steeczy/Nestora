<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Services\LaporanKeuanganService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Laporan keuangan bulanan untuk Pengelola Kost (NST-015, FR-15).
 */
class LaporanKeuanganController extends Controller
{
    public function __construct(
        private readonly LaporanKeuanganService $laporanKeuanganService,
    ) {}

    public function index(Request $request): View|Response
    {
        $user = $request->user();

        abort_unless($user !== null && $user->role === Role::Pengelola, 403);

        $periodeDefault = $this->laporanKeuanganService->periodeDefault();
        $periodeMentah = $request->query('periode');

        if ($periodeMentah === null || $periodeMentah === '') {
            $periode = $periodeDefault;
        } else {
            $validator = Validator::make(
                ['periode' => $periodeMentah],
                ['periode' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/']],
                [
                    'periode.required' => 'Format periode harus YYYY-MM, misalnya 2026-12.',
                    'periode.string' => 'Format periode harus YYYY-MM, misalnya 2026-12.',
                    'periode.regex' => 'Format periode harus YYYY-MM, misalnya 2026-12.',
                ]
            );

            if ($validator->fails()) {
                return response()->view('pengelola.laporan-keuangan.index', [
                    'periode' => is_string($periodeMentah) ? $periodeMentah : '',
                    'periodeDefault' => $periodeDefault,
                    'labelPeriode' => null,
                    'ringkasan' => [
                        'totalTagihan' => '0.00',
                        'totalDiterima' => '0.00',
                        'totalTunggakan' => '0.00',
                        'jumlahTagihan' => 0,
                        'metode' => [],
                    ],
                    'tunggakan' => null,
                    'pesanValidasi' => $validator->errors()->first('periode'),
                ], 422);
            }

            $pesanValidasi = $this->laporanKeuanganService->validasiPeriode($periodeMentah);

            if ($pesanValidasi !== null) {
                return response()->view('pengelola.laporan-keuangan.index', [
                    'periode' => $periodeMentah,
                    'periodeDefault' => $periodeDefault,
                    'labelPeriode' => null,
                    'ringkasan' => [
                        'totalTagihan' => '0.00',
                        'totalDiterima' => '0.00',
                        'totalTunggakan' => '0.00',
                        'jumlahTagihan' => 0,
                        'metode' => [],
                    ],
                    'tunggakan' => null,
                    'pesanValidasi' => $pesanValidasi,
                ], 422);
            }

            $periode = trim($periodeMentah);
        }

        $ringkasan = $this->laporanKeuanganService->ringkasan($periode);
        $tunggakan = $this->laporanKeuanganService->daftarBelumLunas($periode);

        return view('pengelola.laporan-keuangan.index', [
            'periode' => $periode,
            'periodeDefault' => $periodeDefault,
            'labelPeriode' => $ringkasan['labelPeriode'],
            'ringkasan' => $ringkasan,
            'tunggakan' => $tunggakan,
            'pesanValidasi' => null,
        ]);
    }
}
