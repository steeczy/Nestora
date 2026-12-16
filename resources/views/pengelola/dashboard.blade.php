@extends('layouts.app')

@section('title', 'Dashboard')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Dashboard</span>
@endsection

@section('content')
<div class="app-page-head">
    <div class="app-page-head-copy">
        <h1 class="app-page-title">Dashboard</h1>
        <p class="app-text-body text-secondary mb-0">
            Selamat datang, {{ auth()->user()->name }}. Pantau tagihan sewa yang perlu ditindaklanjuti.
        </p>
    </div>

    <a href="{{ route('pengelola.tagihan.index') }}" class="btn btn-nestora app-mobile-btn">Lihat Semua Tagihan</a>
</div>

<div class="row g-3 mb-3 mb-sm-4">
    <div class="col-12 col-sm-4">
        <div class="card card-elevated h-100">
            <div class="card-body p-3">
                <div class="label-mono app-stat-label mb-1">Tagihan Belum Lunas</div>
                <div class="app-stat-value">{{ $ringkasan['belum_lunas'] }}</div>
                <div class="app-text-caption">
                    Seluruh tagihan yang masih memiliki sisa pembayaran.
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-4">
        <div class="card card-elevated h-100">
            <div class="card-body p-3">
                <div class="label-mono app-stat-label mb-1">Tagihan Terlambat</div>
                <div class="app-stat-value {{ $ringkasan['terlambat'] > 0 ? 'text-danger' : '' }}">
                    {{ $ringkasan['terlambat'] }}
                </div>
                <div class="app-text-caption">
                    Sudah melewati tanggal jatuh tempo dan belum lunas.
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-4">
        <div class="card card-elevated h-100">
            <div class="card-body p-3">
                <div class="label-mono app-stat-label mb-1">Mendekati Jatuh Tempo (H-{{ $ambangHari }})</div>
                <div class="app-stat-value">{{ $ringkasan['mendekati_jatuh_tempo'] }}</div>
                <div class="app-text-caption">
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

<div class="d-flex flex-column gap-3 gap-sm-4">
    @foreach ($seksiMonitoring as $seksi)
        <div class="card card-elevated">
            <div class="card-body app-card-body pb-3 d-flex flex-wrap align-items-start align-items-sm-center justify-content-between gap-2">
                <div>
                    <h2 class="h5 fw-semibold mb-1">{{ $seksi['judul'] }}</h2>
                    <p class="app-text-meta text-secondary mb-0">{{ $seksi['keterangan'] }}</p>
                </div>

                @if ($seksi['total'] > count($seksi['daftar']))
                    <span class="app-text-caption">
                        Menampilkan {{ count($seksi['daftar']) }} dari {{ $seksi['total'] }} tagihan
                    </span>
                @endif
            </div>

            @if ($seksi['daftar'] === [])
                <div class="card-body app-card-body pt-0">
                    <div class="alert alert-light border mb-0 py-3 px-3 text-secondary app-text-body">
                        {{ $seksi['kosong'] }}
                    </div>
                </div>
            @else
                {{-- Desktop: tabel penuh mulai ≥1200px --}}
                <div class="table-responsive d-none d-xl-block">
                    <table class="table align-middle mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th scope="col" class="label-mono py-3 px-4 border-bottom">Penghuni</th>
                                <th scope="col" class="label-mono py-3 px-3 border-bottom">Kamar</th>
                                <th scope="col" class="label-mono py-3 px-3 border-bottom">Periode</th>
                                <th scope="col" class="label-mono py-3 px-3 border-bottom">Nominal</th>
                                <th scope="col" class="label-mono py-3 px-3 border-bottom">Dibayar</th>
                                <th scope="col" class="label-mono py-3 px-3 border-bottom">Sisa</th>
                                <th scope="col" class="label-mono py-3 px-3 border-bottom">Jatuh Tempo</th>
                                <th scope="col" class="label-mono py-3 px-4 border-bottom">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($seksi['daftar'] as $baris)
                                <tr>
                                    <td class="px-4 py-3">
                                        <div class="app-text-meta">{{ $baris['nama_penghuni'] }}</div>
                                        <div class="app-text-caption">{{ $baris['no_hp'] }}</div>
                                    </td>
                                    <td class="px-3 py-3">
                                        <div class="fw-semibold">{{ $baris['no_kamar'] }}</div>
                                        <div class="app-text-caption">{{ $baris['tipe_kamar'] }}</div>
                                    </td>
                                    <td class="px-3 py-3 app-text-meta">
                                        {{ $baris['periode_tagihan']->format('d/m/Y') }}
                                    </td>
                                    <td class="px-3 py-3 fw-semibold app-text-meta">
                                        {{ \App\Models\Kamar::formatRupiah($baris['nominal_tagihan']) }}
                                    </td>
                                    <td class="px-3 py-3 app-text-meta">
                                        {{ \App\Models\Kamar::formatRupiah($baris['total_dibayar']) }}
                                    </td>
                                    <td class="px-3 py-3 fw-semibold app-text-meta">
                                        {{ \App\Models\Kamar::formatRupiah($baris['sisa_tagihan']) }}
                                    </td>
                                    <td class="px-3 py-3 app-text-meta">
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

                {{-- Mobile & tablet: daftar card ringkas --}}
                <div class="app-mobile-list d-xl-none px-3 pb-3">
                    @foreach ($seksi['daftar'] as $baris)
                        <article class="app-mobile-card">
                            <div class="app-mobile-card-head">
                                <div>
                                    <h3 class="app-mobile-card-title">{{ $baris['nama_penghuni'] }}</h3>
                                    <div class="app-mobile-card-sub">{{ $baris['no_hp'] }}</div>
                                </div>
                                <x-badge-status :status="$baris['status']" />
                            </div>

                            <dl class="app-kv-list">
                                <div class="app-kv-row">
                                    <dt>Kamar</dt>
                                    <dd>{{ $baris['no_kamar'] }} ({{ $baris['tipe_kamar'] }})</dd>
                                </div>
                                <div class="app-kv-row">
                                    <dt>Periode</dt>
                                    <dd>{{ $baris['periode_tagihan']->format('d/m/Y') }}</dd>
                                </div>
                                <div class="app-kv-row">
                                    <dt>Nominal</dt>
                                    <dd>{{ \App\Models\Kamar::formatRupiah($baris['nominal_tagihan']) }}</dd>
                                </div>
                                <div class="app-kv-row">
                                    <dt>Dibayar</dt>
                                    <dd>{{ \App\Models\Kamar::formatRupiah($baris['total_dibayar']) }}</dd>
                                </div>
                                <div class="app-kv-row">
                                    <dt>Sisa</dt>
                                    <dd class="fw-semibold">{{ \App\Models\Kamar::formatRupiah($baris['sisa_tagihan']) }}</dd>
                                </div>
                                <div class="app-kv-row">
                                    <dt>Jatuh Tempo</dt>
                                    <dd>{{ $baris['jatuh_tempo']->format('d/m/Y') }}</dd>
                                </div>
                            </dl>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    @endforeach
</div>
@endsection
