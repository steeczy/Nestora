@extends('layouts.app')

@section('title', 'Detail Tagihan')

@section('breadcrumb')
    Beranda /
    <a href="{{ route('penghuni.tagihan.index') }}" class="text-decoration-none text-secondary">Tagihan Saya</a> /
    <span class="fw-medium text-dark">#{{ $tagihan->id_tagihan }}</span>
@endsection

@section('content')
@php
    $detail = $tagihan->detailPemesanan;
    $kamar = $detail->kamar;
    $status = $tagihan->statusTampilan();
    $totalDibayar = $tagihan->totalDibayar();
    $sisaTagihan = $tagihan->sisaTagihan();
@endphp

<div class="app-page-head">
    <div class="app-page-head-copy">
        <div class="app-page-title-row">
            <h1 class="app-page-title">Tagihan #{{ $tagihan->id_tagihan }}</h1>
            <x-badge-status :status="$status" />
        </div>
        <p class="app-text-body text-secondary mb-0">
            Kamar {{ $kamar->no_kamar }} &middot; {{ $kamar->tipe }}
        </p>
    </div>

    <div class="app-action-buttons">
        <a href="{{ route('penghuni.tagihan.index') }}" class="btn btn-outline-nestora">Kembali</a>
    </div>
</div>

<div class="row g-3 g-lg-4">
    <div class="col-12 col-lg-7">
        <div class="card card-elevated h-100">
            <div class="card-body app-card-body">
                <div class="label-mono mb-3">Informasi Kamar &amp; Periode Sewa</div>

                <dl class="row app-dl app-detail-text mb-0">
                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Kamar</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2">{{ $kamar->no_kamar }} ({{ $kamar->tipe }})</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Jenis Sewa</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2">{{ $detail->jenis_sewa->label() }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Periode Tagihan</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2">{{ $tagihan->periode_tagihan->format('d/m/Y') }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Masa Sewa</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2">
                        {{ $detail->tgl_checkin->format('d/m/Y') }} &ndash; {{ $detail->tgl_checkout->format('d/m/Y') }}
                    </dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Tanggal Terbit</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2">{{ $tagihan->tgl_tagihan->format('d/m/Y') }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Jatuh Tempo</dt>
                    <dd class="col-12 col-sm-8 mb-0">{{ $tagihan->jatuh_tempo->format('d/m/Y') }}</dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card card-elevated h-100">
            <div class="card-body app-card-body">
                <div class="label-mono mb-3">Ringkasan Pembayaran</div>

                <dl class="app-kv-list mb-0 app-detail-text">
                    <div class="app-kv-row">
                        <dt>Nominal Tagihan</dt>
                        <dd class="fw-semibold">{{ \App\Models\Kamar::formatRupiah($tagihan->nominal_tagihan) }}</dd>
                    </div>
                    <div class="app-kv-row">
                        <dt>Total Dibayar</dt>
                        <dd>{{ \App\Models\Kamar::formatRupiah($totalDibayar) }}</dd>
                    </div>
                    <div class="app-kv-row">
                        <dt>Sisa Tagihan</dt>
                        <dd class="fw-semibold">{{ \App\Models\Kamar::formatRupiah($sisaTagihan) }}</dd>
                    </div>
                </dl>

                <hr class="my-3">

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <span class="app-text-meta">Status Tagihan</span>
                    <x-badge-status :status="$status" />
                </div>
            </div>
        </div>
    </div>
</div>

@if (! $tagihan->sudahLunas())
    <div class="card card-elevated mt-3 mt-lg-4">
        <div class="card-body app-card-body">
            <div class="label-mono mb-2">Pembayaran Online</div>

            @if (session()->has('snap_token'))
                <div class="alert alert-info">
                    Transaksi pembayaran sudah disiapkan.
                    Klik tombol di bawah untuk membuka halaman pembayaran Midtrans.
                </div>

                <button
                    type="button"
                    id="btn-buka-snap"
                    class="btn btn-primary"
                >
                    Lanjutkan Pembayaran
                </button>

                <div
                    id="midtrans-result"
                    class="mt-3 app-text-meta"
                    role="status"
                    aria-live="polite"
                ></div>

                @php
                    $snapUrl = config('services.midtrans.is_production')
                        ? 'https://app.midtrans.com/snap/snap.js'
                        : 'https://app.sandbox.midtrans.com/snap/snap.js';
                @endphp

                <script
                    src="{{ $snapUrl }}"
                    data-client-key="{{ config('services.midtrans.client_key') }}">
                </script>

                <script>
                    document.getElementById('btn-buka-snap')
                        .addEventListener('click', function () {
                            const button = this;
                            const result = document.getElementById('midtrans-result');
                            const snapToken = @json(session('snap_token'));

                            if (!window.snap) {
                                result.textContent =
                                    'Layanan pembayaran gagal dimuat. Periksa koneksi internet lalu muat ulang halaman.';
                                return;
                            }

                            button.disabled = true;

                            window.snap.pay(snapToken, {
                                onSuccess: function () {
                                    result.textContent =
                                        'Pembayaran diterima oleh Midtrans. Status tagihan akan diperbarui setelah notifikasi server diproses.';
                                },

                                onPending: function () {
                                    result.textContent =
                                        'Pembayaran masih menunggu penyelesaian. Silakan periksa kembali status tagihan.';
                                    button.disabled = false;
                                },

                                onError: function () {
                                    result.textContent =
                                        'Terjadi kendala saat memproses pembayaran. Silakan coba kembali.';
                                    button.disabled = false;
                                },

                                onClose: function () {
                                    result.textContent =
                                        'Jendela pembayaran ditutup. Transaksi belum tentu gagal. Periksa status sebelum mencoba kembali.';
                                    button.disabled = false;
                                }
                            });
                        });
                </script>
            @else
                <p class="text-secondary app-text-meta mb-3">
                    Silakan lanjutkan pembayaran melalui metode pembayaran
                    yang tersedia di Midtrans.
                </p>

                <form
                    method="POST"
                    action="{{ route('penghuni.tagihan.bayar-online', $tagihan) }}"
                >
                    @csrf

                    <button type="submit" class="btn btn-primary">
                        Bayar Online
                    </button>
                </form>
            @endif
        </div>
    </div>
@endif
@endsection
