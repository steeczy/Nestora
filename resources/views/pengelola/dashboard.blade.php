@extends('layouts.app')

@section('title', 'Dashboard')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Dashboard</span>
@endsection

@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 fw-semibold mb-1">Dashboard</h1>
        <p class="text-secondary mb-0" style="font-size:.875rem">
            Selamat datang, {{ auth()->user()->name }}. Pantau tagihan sewa yang perlu ditindaklanjuti.
        </p>
    </div>

    <a href="{{ route('pengelola.tagihan.index') }}" class="btn btn-nestora">Lihat Semua Tagihan</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="card h-100">
            <div class="card-body p-3">
                <div class="label-mono mb-1">Tagihan Belum Lunas</div>
                <div class="h3 fw-semibold mb-1">{{ $ringkasan['belum_lunas'] }}</div>
                <div class="text-secondary" style="font-size:.8125rem">
                    Seluruh tagihan yang masih memiliki sisa pembayaran.
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-4">
        <div class="card h-100">
            <div class="card-body p-3">
                <div class="label-mono mb-1">Tagihan Terlambat</div>
                <div class="h3 fw-semibold mb-1 {{ $ringkasan['terlambat'] > 0 ? 'text-danger' : '' }}">
                    {{ $ringkasan['terlambat'] }}
                </div>
                <div class="text-secondary" style="font-size:.8125rem">
                    Sudah melewati tanggal jatuh tempo dan belum lunas.
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-4">
        <div class="card h-100">
            <div class="card-body p-3">
                <div class="label-mono mb-1">Mendekati Jatuh Tempo (H-{{ $ambangHari }})</div>
                <div class="h3 fw-semibold mb-1">{{ $ringkasan['mendekati_jatuh_tempo'] }}</div>
                <div class="text-secondary" style="font-size:.8125rem">
                    Jatuh tempo hari ini sampai {{ $ambangHari }} hari ke depan.
                </div>
            </div>
        </div>
    </div>
</div>

@php
    $seksiMonitoring = [
        [
            'judul' => 'Tagihan Mendekati Jatuh Tempo',
            'keterangan' => "Belum lunas dengan jatuh tempo hari ini hingga {$ambangHari} hari ke depan.",
            'daftar' => $mendekatiJatuhTempo,
            'total' => $ringkasan['mendekati_jatuh_tempo'],
            'kosong' => "Tidak ada tagihan yang mendekati jatuh tempo dalam {$ambangHari} hari ke depan.",
        ],
        [
            'judul' => 'Tagihan Terlambat',
            'keterangan' => 'Belum lunas dan sudah melewati tanggal jatuh tempo.',
            'daftar' => $terlambat,
            'total' => $ringkasan['terlambat'],
            'kosong' => 'Tidak ada tagihan terlambat saat ini.',
        ],
    ];
@endphp

<div class="d-flex flex-column gap-4">
    @foreach ($seksiMonitoring as $seksi)
        <div class="card">
            <div class="card-body p-4 pb-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <h2 class="h5 fw-semibold mb-1">{{ $seksi['judul'] }}</h2>
                    <p class="text-secondary mb-0" style="font-size:.875rem">{{ $seksi['keterangan'] }}</p>
                </div>

                @if ($seksi['total'] > count($seksi['daftar']))
                    <span class="text-secondary" style="font-size:.8125rem">
                        Menampilkan {{ count($seksi['daftar']) }} dari {{ $seksi['total'] }} tagihan
                    </span>
                @endif
            </div>

            @if ($seksi['daftar'] === [])
                <div class="card-body pt-0 pb-4 px-4">
                    <div class="alert alert-light border mb-0 py-3 px-3 text-secondary" style="font-size:.875rem">
                        {{ $seksi['kosong'] }}
                    </div>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th class="label-mono py-3 px-4 border-bottom">Penghuni</th>
                                <th class="label-mono py-3 px-3 border-bottom">Kamar</th>
                                <th class="label-mono py-3 px-3 border-bottom">Periode</th>
                                <th class="label-mono py-3 px-3 border-bottom">Nominal</th>
                                <th class="label-mono py-3 px-3 border-bottom">Dibayar</th>
                                <th class="label-mono py-3 px-3 border-bottom">Sisa</th>
                                <th class="label-mono py-3 px-3 border-bottom">Jatuh Tempo</th>
                                <th class="label-mono py-3 px-4 border-bottom">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($seksi['daftar'] as $baris)
                                <tr>
                                    <td class="px-4 py-3">
                                        <div style="font-size:.875rem">{{ $baris['nama_penghuni'] }}</div>
                                        <div class="text-secondary" style="font-size:.8125rem">{{ $baris['no_hp'] }}</div>
                                    </td>
                                    <td class="px-3 py-3">
                                        <div class="fw-semibold">{{ $baris['no_kamar'] }}</div>
                                        <div class="text-secondary" style="font-size:.8125rem">{{ $baris['tipe_kamar'] }}</div>
                                    </td>
                                    <td class="px-3 py-3" style="font-size:.875rem">
                                        {{ $baris['periode_tagihan']->format('d/m/Y') }}
                                    </td>
                                    <td class="px-3 py-3 fw-semibold" style="font-size:.875rem">
                                        {{ \App\Models\Kamar::formatRupiah($baris['nominal_tagihan']) }}
                                    </td>
                                    <td class="px-3 py-3" style="font-size:.875rem">
                                        {{ \App\Models\Kamar::formatRupiah($baris['total_dibayar']) }}
                                    </td>
                                    <td class="px-3 py-3 fw-semibold" style="font-size:.875rem">
                                        {{ \App\Models\Kamar::formatRupiah($baris['sisa_tagihan']) }}
                                    </td>
                                    <td class="px-3 py-3" style="font-size:.875rem">
                                        {{ $baris['jatuh_tempo']->format('d/m/Y') }}
                                    </td>
                                    <td class="px-4 py-3">
                                        <x-badge-status :status="$baris['status']" />
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endforeach
</div>
@endsection
