@extends('layouts.app')

@section('title', 'Laporan Keuangan')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Laporan Keuangan</span>
@endsection

@section('content')
<div class="app-page-head">
    <div class="app-page-head-copy">
        <div class="label-mono mb-2">Rekap Keuangan Bulanan</div>
        <h1 class="app-page-title">Laporan Keuangan</h1>
        <p class="app-text-body text-secondary mb-0">
            Rekap tagihan, pembayaran diterima, dan tunggakan berdasarkan periode.
        </p>
    </div>
</div>

<div class="card card-elevated riwayat-filter-card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('pengelola.laporan-keuangan.index') }}" class="row g-3 align-items-end" novalidate>
            <div class="col-12 col-md-5">
                <label for="periode" class="label-section d-block mb-2">Periode Laporan</label>
                <input type="month" name="periode" id="periode"
                       class="form-control @if ($pesanValidasi) is-invalid @endif"
                       value="{{ $periode }}"
                       placeholder="YYYY-MM">
                @if ($pesanValidasi)
                    <div class="invalid-feedback d-block">{{ $pesanValidasi }}</div>
                @endif
            </div>
            <div class="col-12 col-md-auto">
                <div class="riwayat-filter-actions">
                    <button type="submit" class="btn btn-nestora">Terapkan</button>
                    <a href="{{ route('pengelola.laporan-keuangan.index') }}" class="btn btn-outline-nestora">Reset</a>
                </div>
            </div>
        </form>
        <div class="app-text-caption text-secondary mt-3">
            Periode berjalan: {{ $periodeDefault }} (Asia/Jakarta).
            @if ($labelPeriode)
                Menampilkan {{ $labelPeriode }}.
            @endif
        </div>
    </div>
</div>

@if ($pesanValidasi)
    <div class="alert alert-danger" role="alert">{{ $pesanValidasi }}</div>
@else
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <div class="card card-elevated dash-stat dash-stat-sage h-100">
                <div class="card-body">
                    <div class="dash-stat-top">
                        <div class="label-mono app-stat-label">Total Tagihan</div>
                    </div>
                    <div class="app-stat-value">{{ \App\Models\Kamar::formatRupiah($ringkasan['totalTagihan']) }}</div>
                    <div class="app-text-caption">
                        Total nominal tagihan dengan periode tagihan pada {{ $labelPeriode }}.
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card card-elevated dash-stat dash-stat-beige h-100">
                <div class="card-body">
                    <div class="dash-stat-top">
                        <div class="label-mono app-stat-label">Total Pembayaran Diterima</div>
                    </div>
                    <div class="app-stat-value">{{ \App\Models\Kamar::formatRupiah($ringkasan['totalDiterima']) }}</div>
                    <div class="app-text-caption">
                        Pembayaran berhasil dengan tanggal pembayaran diterima pada {{ $labelPeriode }}.
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card card-elevated dash-stat dash-stat-danger h-100">
                <div class="card-body">
                    <div class="dash-stat-top">
                        <div class="label-mono app-stat-label">Total Tunggakan</div>
                    </div>
                    <div class="app-stat-value">{{ \App\Models\Kamar::formatRupiah($ringkasan['totalTunggakan']) }}</div>
                    <div class="app-text-caption">
                        Sisa tagihan belum lunas pada periode {{ $labelPeriode }}.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <section class="card card-elevated mb-4">
        <div class="card-body app-card-body">
            <div class="label-mono mb-1">Rekap Pembayaran</div>
            <h2 class="h5 fw-semibold mb-3">Pembayaran Berdasarkan Metode</h2>
            @if ($ringkasan['metode'] === [])
                <p class="app-text-meta text-secondary mb-0">Belum ada pembayaran berhasil pada periode ini.</p>
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col" class="label-mono">Metode</th>
                                <th scope="col" class="label-mono text-end">Total Diterima</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($ringkasan['metode'] as $baris)
                                <tr>
                                    <td class="app-text-meta">{{ $baris['label'] }}</td>
                                    <td class="app-text-meta text-end fw-semibold">{{ \App\Models\Kamar::formatRupiah($baris['total']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <div class="app-text-caption text-secondary mt-3">
                Metode Online: Belum tersedia — menunggu integrasi NST-010.
            </div>
        </div>
    </section>

    <section>
        <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
            <div>
                <div class="label-mono mb-1">Tindak Lanjut</div>
                <h2 class="h5 fw-semibold mb-1">Daftar Tagihan Belum Lunas</h2>
                <p class="app-text-meta text-secondary mb-0">
                    Tagihan periode {{ $labelPeriode }} yang masih memiliki sisa pembayaran.
                </p>
            </div>
            @if ($tunggakan->total() > 0)
                <span class="badge rounded-pill fw-medium badge-soft-beige">{{ $tunggakan->total() }} tagihan</span>
            @endif
        </div>

        @if ($ringkasan['jumlahTagihan'] === 0)
            <div class="card card-elevated">
                <div class="card-body app-empty-state">
                    <div class="app-empty-icon mx-auto mb-3">L</div>
                    <h2 class="h5 fw-semibold mb-1">Belum ada data tagihan pada periode ini.</h2>
                    <p class="app-text-meta text-secondary mb-0">
                        Tidak terdapat tagihan dengan periode tagihan pada {{ $labelPeriode }}.
                    </p>
                </div>
            </div>
        @elseif ($tunggakan->isEmpty())
            <div class="card card-elevated">
                <div class="card-body app-empty-state">
                    <div class="app-empty-icon mx-auto mb-3">L</div>
                    <h2 class="h5 fw-semibold mb-1">Tidak ada tagihan yang belum lunas pada periode ini.</h2>
                    <p class="app-text-meta text-secondary mb-0">
                        Seluruh tagihan pada {{ $labelPeriode }} sudah lunas.
                    </p>
                </div>
            </div>
        @else
            <div class="card card-elevated d-none d-xl-block">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col" class="label-mono px-4 py-3">Penghuni</th>
                                <th scope="col" class="label-mono px-3 py-3">Kamar</th>
                                <th scope="col" class="label-mono px-3 py-3">Periode</th>
                                <th scope="col" class="label-mono px-3 py-3 text-end">Nominal Tagihan</th>
                                <th scope="col" class="label-mono px-3 py-3 text-end">Sudah Dibayar</th>
                                <th scope="col" class="label-mono px-3 py-3 text-end">Sisa</th>
                                <th scope="col" class="label-mono px-3 py-3">Jatuh Tempo</th>
                                <th scope="col" class="label-mono px-4 py-3">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tunggakan as $baris)
                                <tr>
                                    <td class="px-4 py-3">
                                        <div class="fw-medium app-text-meta">{{ $baris['nama_penghuni'] }}</div>
                                        @if ($baris['no_hp'])
                                            <div class="app-text-caption">{{ $baris['no_hp'] }}</div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3">
                                        <div class="fw-semibold">{{ $baris['no_kamar'] }}</div>
                                        <div class="app-text-caption">{{ $baris['tipe_kamar'] }}</div>
                                    </td>
                                    <td class="px-3 py-3 app-text-meta">{{ $baris['periode_tagihan']->format('d/m/Y') }}</td>
                                    <td class="px-3 py-3 app-text-meta text-end">{{ \App\Models\Kamar::formatRupiah($baris['nominal_tagihan']) }}</td>
                                    <td class="px-3 py-3 app-text-meta text-end">{{ \App\Models\Kamar::formatRupiah($baris['total_dibayar']) }}</td>
                                    <td class="px-3 py-3 app-text-meta text-end fw-semibold">{{ \App\Models\Kamar::formatRupiah($baris['sisa_tagihan']) }}</td>
                                    <td class="px-3 py-3 app-text-meta">{{ $baris['jatuh_tempo']->format('d/m/Y') }}</td>
                                    <td class="px-4 py-3"><x-badge-status :status="$baris['status']" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="app-mobile-list d-xl-none">
                @foreach ($tunggakan as $baris)
                    <article class="app-mobile-card">
                        <div class="app-mobile-card-head">
                            <div>
                                <h3 class="app-mobile-card-title">{{ $baris['nama_penghuni'] }}</h3>
                                @if ($baris['no_hp'])
                                    <div class="app-mobile-card-sub">{{ $baris['no_hp'] }}</div>
                                @endif
                                <div class="app-mobile-card-sub">Kamar {{ $baris['no_kamar'] }} &middot; {{ $baris['tipe_kamar'] }}</div>
                            </div>
                            <x-badge-status :status="$baris['status']" />
                        </div>

                        <div>
                            <div class="app-mobile-card-sub">Sisa Tagihan</div>
                            <div class="app-mobile-amount">{{ \App\Models\Kamar::formatRupiah($baris['sisa_tagihan']) }}</div>
                        </div>

                        <dl class="app-kv-list">
                            <div class="app-kv-row">
                                <dt>Periode</dt>
                                <dd>{{ $baris['periode_tagihan']->format('d/m/Y') }}</dd>
                            </div>
                            <div class="app-kv-row">
                                <dt>Nominal Tagihan</dt>
                                <dd>{{ \App\Models\Kamar::formatRupiah($baris['nominal_tagihan']) }}</dd>
                            </div>
                            <div class="app-kv-row">
                                <dt>Sudah Dibayar</dt>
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

            <div class="mt-3">
                {{ $tunggakan->withQueryString()->links() }}
            </div>
        @endif
    </section>
@endif
@endsection
