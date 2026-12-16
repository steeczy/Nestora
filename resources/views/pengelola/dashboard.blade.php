@extends('layouts.app')

@section('title', 'Dashboard')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Dashboard</span>
@endsection

@section('content')
<div class="app-page-head">
    <div class="app-page-head-copy">
        <div class="label-mono mb-2">Ringkasan Operasional</div>
        <h1 class="app-page-title">Dashboard Pengelola</h1>
        <p class="app-text-body text-secondary mb-0">
            Selamat datang kembali, {{ auth()->user()->name }}. Pantau kondisi tagihan dan aktivitas operasional Nestora dari satu tempat.
        </p>
    </div>

    <a href="{{ route('pengelola.tagihan.index') }}" class="btn btn-nestora app-mobile-btn">Lihat Semua Tagihan</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="card card-elevated dash-stat dash-stat-sage h-100">
            <div class="card-body">
                <div class="dash-stat-top">
                    <span class="dash-stat-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v16H4z"/><path d="M8 9h8M8 13h5"/></svg>
                    </span>
                    <div class="label-mono app-stat-label">Tagihan Belum Lunas</div>
                </div>
                <div class="dash-stat-value">{{ $ringkasan['belum_lunas'] }}</div>
                <div class="app-text-caption">
                    Seluruh tagihan yang masih memiliki sisa pembayaran.
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-4">
        <div class="card card-elevated dash-stat dash-stat-danger h-100">
            <div class="card-body">
                <div class="dash-stat-top">
                    <span class="dash-stat-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>
                    </span>
                    <div class="label-mono app-stat-label">Tagihan Terlambat</div>
                </div>
                <div class="dash-stat-value {{ $ringkasan['terlambat'] > 0 ? 'text-danger' : '' }}">
                    {{ $ringkasan['terlambat'] }}
                </div>
                <div class="app-text-caption">
                    Sudah melewati tanggal jatuh tempo dan belum lunas.
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-4">
        <div class="card card-elevated dash-stat dash-stat-beige h-100">
            <div class="card-body">
                <div class="dash-stat-top">
                    <span class="dash-stat-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>
                    </span>
                    <div class="label-mono app-stat-label">Mendekati Jatuh Tempo (H-{{ $ambangHari }})</div>
                </div>
                <div class="dash-stat-value">{{ $ringkasan['mendekati_jatuh_tempo'] }}</div>
                <div class="app-text-caption">
                    Jatuh tempo hari ini sampai {{ $ambangHari }} hari ke depan.
                </div>
            </div>
        </div>
    </div>
</div>

<section class="card card-elevated mb-4 dash-chart-card" aria-labelledby="judul-grafik-pendapatan">
    <div class="card-body">
        <div class="dash-chart-head">
            <div>
                <div class="label-mono mb-1">Grafik Pendapatan</div>
                <h2 class="h5 fw-semibold mb-1" id="judul-grafik-pendapatan">Pendapatan Bulanan</h2>
                <p class="app-text-meta text-secondary mb-0">
                    Pendapatan yang benar-benar diterima dari pembayaran berhasil berdasarkan tanggal pembayaran.
                </p>
            </div>

            <form method="GET" action="{{ route('pengelola.dashboard') }}" class="dash-chart-filter">
                <div>
                    <label for="filter-tahun" class="form-label app-text-caption mb-1">Tahun</label>
                    <input
                        type="number"
                        id="filter-tahun"
                        name="tahun"
                        min="{{ \App\Services\LaporanKeuanganService::TAHUN_MIN }}"
                        max="{{ \App\Services\LaporanKeuanganService::TAHUN_MAKS }}"
                        step="1"
                        value="{{ $tahun }}"
                        class="form-control form-control-sm dash-chart-year-input"
                        @if ($pesanValidasi) aria-describedby="galat-tahun" aria-invalid="true" @endif
                    >
                </div>
                <button type="submit" class="btn btn-nestora btn-sm">Tampilkan</button>
            </form>
        </div>

        @if ($pesanValidasi)
            <div id="galat-tahun" class="alert alert-danger py-2 px-3 app-text-meta mb-3" role="alert">
                {{ $pesanValidasi }}
            </div>
        @endif

        @if ($grafik !== null)
            <div class="dash-chart-total-wrap">
                <div>
                    <div class="label-mono text-secondary mb-1">Total Pendapatan {{ $grafik['tahun'] }}</div>
                    <div class="dash-chart-total">{{ \App\Models\Kamar::formatRupiah($grafik['total']) }}</div>
                </div>
                <div class="app-text-caption">
                    Pembayaran berhasil diterima sepanjang tahun {{ $grafik['tahun'] }}.
                </div>
            </div>

            @if (! $grafik['adaData'])
                <div class="dash-chart-empty" role="status">
                    Belum ada transaksi pembayaran pada tahun yang dipilih.
                </div>
            @else
                @php
                    $bulanTertinggi = array_values(array_map(
                        fn (array $baris): string => $baris['nama'],
                        array_filter($grafik['bulan'], fn (array $baris): bool => $baris['tertinggi'])
                    ));
                @endphp

                <div class="app-text-caption mb-2">
                    Bulan tertinggi: {{ implode(', ', $bulanTertinggi) }}.
                </div>

                <div
                    class="dash-chart-plot"
                    role="group"
                    aria-label="Grafik batang pendapatan bulanan tahun {{ $grafik['tahun'] }}"
                >
                    @foreach ($grafik['bulan'] as $baris)
                        <div
                            class="dash-chart-bar {{ $baris['tertinggi'] ? 'dash-chart-bar--highest' : '' }}"
                            title="{{ $baris['nama'] }} {{ $grafik['tahun'] }}: {{ \App\Models\Kamar::formatRupiah($baris['total']) }}"
                        >
                            @if ($baris['tertinggi'])
                                <span class="dash-chart-flag d-none d-lg-block">Tertinggi</span>
                            @else
                                <span class="dash-chart-flag d-none d-lg-block" aria-hidden="true">&nbsp;</span>
                            @endif

                            <div class="dash-chart-track" aria-hidden="true">
                                <div
                                    class="dash-chart-fill {{ $baris['adaNilai'] ? '' : 'dash-chart-fill--zero' }}"
                                    style="--bar-height: {{ $baris['tinggi'] }}%;"
                                ></div>
                            </div>

                            <span class="dash-chart-label" aria-hidden="true">{{ $baris['singkat'] }}</span>
                            <span class="visually-hidden">
                                {{ $baris['nama'] }} {{ $grafik['tahun'] }}: {{ \App\Models\Kamar::formatRupiah($baris['total']) }}{{ $baris['tertinggi'] ? ', bulan tertinggi' : '' }}
                            </span>
                        </div>
                    @endforeach
                </div>

                <details class="dash-chart-details mt-3">
                    <summary>Lihat rincian bulanan</summary>
                    <div class="table-responsive mt-2">
                        <table class="table table-sm align-middle mb-0 dash-table">
                            <caption class="visually-hidden">
                                Rincian pendapatan bulanan tahun {{ $grafik['tahun'] }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col" class="label-mono py-2 px-3 border-bottom">Bulan</th>
                                    <th scope="col" class="label-mono py-2 px-3 border-bottom text-end">Pendapatan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($grafik['bulan'] as $baris)
                                    <tr>
                                        <th scope="row" class="px-3 py-2 fw-medium app-text-meta">
                                            {{ $baris['nama'] }}
                                            @if ($baris['tertinggi'])
                                                <span class="badge rounded-pill fw-medium dash-panel-count ms-1">Tertinggi</span>
                                            @endif
                                        </th>
                                        <td class="px-3 py-2 app-text-meta text-end dash-num">
                                            {{ \App\Models\Kamar::formatRupiah($baris['total']) }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th scope="row" class="px-3 py-2 fw-semibold app-text-meta">Total</th>
                                    <td class="px-3 py-2 fw-semibold app-text-meta text-end dash-num">
                                        {{ \App\Models\Kamar::formatRupiah($grafik['total']) }}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </details>
            @endif
        @endif
    </div>
</section>

@php
    $seksiMonitoring = [
        [
            'judul' => 'Tagihan Terlambat',
            'keterangan' => 'Belum lunas dan sudah melewati tanggal jatuh tempo.',
            'daftar' => $terlambat,
            'total' => $ringkasan['terlambat'],
            'kosong' => 'Tidak ada tagihan terlambat saat ini.',
            'tone' => 'danger',
        ],
        [
            'judul' => 'Tagihan Mendekati Jatuh Tempo',
            'keterangan' => "Belum lunas dengan jatuh tempo hari ini hingga {$ambangHari} hari ke depan.",
            'daftar' => $mendekatiJatuhTempo,
            'total' => $ringkasan['mendekati_jatuh_tempo'],
            'kosong' => "Tidak ada tagihan yang mendekati jatuh tempo dalam {$ambangHari} hari ke depan.",
            'tone' => 'beige',
        ],
    ];
@endphp

<div class="d-flex flex-column gap-3 gap-sm-4 mb-4">
    @foreach ($seksiMonitoring as $seksi)
        <section class="card card-elevated dash-panel dash-panel-{{ $seksi['tone'] }}">
            <div class="card-body dash-panel-head">
                <div class="dash-panel-title-wrap">
                    <span class="dash-panel-dot" aria-hidden="true"></span>
                    <div>
                        <h2 class="h5 fw-semibold mb-1">{{ $seksi['judul'] }}</h2>
                        <p class="app-text-meta text-secondary mb-0">{{ $seksi['keterangan'] }}</p>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    @if ($seksi['total'] > count($seksi['daftar']))
                        <span class="app-text-caption">
                            Menampilkan {{ count($seksi['daftar']) }} dari {{ $seksi['total'] }} tagihan
                        </span>
                    @endif
                    <span class="badge rounded-pill fw-medium dash-panel-count">{{ $seksi['total'] }} tagihan</span>
                </div>
            </div>

            @if ($seksi['daftar'] === [])
                <div class="card-body dash-panel-body pt-0">
                    <div class="dash-empty">
                        <span class="dash-empty-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4 4L19 7"/></svg>
                        </span>
                        <span>{{ $seksi['kosong'] }}</span>
                    </div>
                </div>
            @else
                {{-- Desktop: tabel penuh mulai ≥1200px --}}
                <div class="table-responsive d-none d-xl-block">
                    <table class="table align-middle mb-0 dash-table">
                        <thead>
                            <tr>
                                <th scope="col" class="label-mono py-3 px-4 border-bottom">Penghuni</th>
                                <th scope="col" class="label-mono py-3 px-3 border-bottom">Kamar</th>
                                <th scope="col" class="label-mono py-3 px-3 border-bottom">Periode</th>
                                <th scope="col" class="label-mono py-3 px-3 border-bottom text-end">Nominal</th>
                                <th scope="col" class="label-mono py-3 px-3 border-bottom text-end">Dibayar</th>
                                <th scope="col" class="label-mono py-3 px-3 border-bottom text-end">Sisa</th>
                                <th scope="col" class="label-mono py-3 px-3 border-bottom">Jatuh Tempo</th>
                                <th scope="col" class="label-mono py-3 px-4 border-bottom">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($seksi['daftar'] as $baris)
                                <tr>
                                    <td class="px-4 py-3">
                                        <div class="fw-medium app-text-meta">{{ $baris['nama_penghuni'] }}</div>
                                        <div class="app-text-caption">{{ $baris['no_hp'] }}</div>
                                    </td>
                                    <td class="px-3 py-3">
                                        <div class="fw-semibold">{{ $baris['no_kamar'] }}</div>
                                        <div class="app-text-caption">{{ $baris['tipe_kamar'] }}</div>
                                    </td>
                                    <td class="px-3 py-3 app-text-meta">
                                        {{ $baris['periode_tagihan']->format('d/m/Y') }}
                                    </td>
                                    <td class="px-3 py-3 app-text-meta text-end dash-num">
                                        {{ \App\Models\Kamar::formatRupiah($baris['nominal_tagihan']) }}
                                    </td>
                                    <td class="px-3 py-3 app-text-meta text-end dash-num">
                                        {{ \App\Models\Kamar::formatRupiah($baris['total_dibayar']) }}
                                    </td>
                                    <td class="px-3 py-3 fw-semibold app-text-meta text-end dash-num">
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
                <div class="app-mobile-list d-xl-none px-3 pb-3 px-sm-4">
                    @foreach ($seksi['daftar'] as $baris)
                        <article class="app-mobile-card dash-bill-card">
                            <div class="app-mobile-card-head">
                                <div>
                                    <h3 class="app-mobile-card-title">{{ $baris['nama_penghuni'] }}</h3>
                                    <div class="app-mobile-card-sub">{{ $baris['no_hp'] }}</div>
                                </div>
                                <x-badge-status :status="$baris['status']" />
                            </div>

                            <div class="dash-bill-amount">
                                <span class="app-mobile-card-sub">Sisa Tagihan</span>
                                <span class="dash-bill-amount-value">{{ \App\Models\Kamar::formatRupiah($baris['sisa_tagihan']) }}</span>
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
                                    <dt>Jatuh Tempo</dt>
                                    <dd>{{ $baris['jatuh_tempo']->format('d/m/Y') }}</dd>
                                </div>
                            </dl>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    @endforeach
</div>

<section>
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
        <div>
            <h2 class="h5 fw-semibold mb-1">Akses Cepat</h2>
            <p class="app-text-meta text-secondary mb-0">Pintasan menuju aktivitas operasional sehari-hari.</p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-sm-6 col-xl-3">
            <a href="{{ route('pengelola.kamar.index') }}" class="card card-elevated dash-quick card-body">
                <span class="dash-quick-icon" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5L12 4l9 6.5V20H3z"/><path d="M9 20v-6h6v6"/></svg>
                </span>
                <span class="dash-quick-title">Data Kamar</span>
                <span class="dash-quick-desc">Kelola kamar, tarif, dan ketersediaan.</span>
            </a>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <a href="{{ route('pengelola.pemesanan.index') }}" class="card card-elevated dash-quick card-body">
                <span class="dash-quick-icon" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/></svg>
                </span>
                <span class="dash-quick-title">Pemesanan</span>
                <span class="dash-quick-desc">Tinjau dan proses reservasi penghuni.</span>
            </a>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <a href="{{ route('pengelola.tagihan.index') }}" class="card card-elevated dash-quick card-body">
                <span class="dash-quick-icon" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v16H4z"/><path d="M8 9h8M8 13h5"/></svg>
                </span>
                <span class="dash-quick-title">Tagihan</span>
                <span class="dash-quick-desc">Buat tagihan dan catat pembayaran tunai.</span>
            </a>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <a href="{{ route('pengelola.riwayat-pembayaran.index') }}" class="card card-elevated dash-quick card-body">
                <span class="dash-quick-icon" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                </span>
                <span class="dash-quick-title">Riwayat Pembayaran</span>
                <span class="dash-quick-desc">Telusuri histori tagihan dan transaksi.</span>
            </a>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <a href="{{ route('pengelola.notifikasi.index') }}" class="card card-elevated dash-quick card-body">
                <span class="dash-quick-icon" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 16V11a6 6 0 1 1 12 0v5l2 2H4z"/><path d="M10 20h4"/></svg>
                </span>
                <span class="dash-quick-title">Notifikasi</span>
                <span class="dash-quick-desc">Pantau pengajuan terbaru dan pembaruan sistem.</span>
            </a>
        </div>
    </div>
</section>
@endsection
