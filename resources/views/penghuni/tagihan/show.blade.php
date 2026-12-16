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

<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1">
            <h1 class="h3 fw-semibold mb-0">Tagihan #{{ $tagihan->id_tagihan }}</h1>
            <x-badge-status :status="$status" />
        </div>
        <p class="text-secondary mb-0" style="font-size:.875rem">
            Kamar {{ $kamar->no_kamar }} &middot; {{ $kamar->tipe }}
        </p>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('penghuni.tagihan.index') }}" class="btn btn-outline-nestora">Kembali</a>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-body p-4">
                <div class="label-mono mb-3">Informasi Kamar &amp; Periode Sewa</div>

                <dl class="row mb-0" style="font-size:.9375rem">
                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Kamar</dt>
                    <dd class="col-sm-8 mb-2">{{ $kamar->no_kamar }} ({{ $kamar->tipe }})</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Jenis Sewa</dt>
                    <dd class="col-sm-8 mb-2">{{ $detail->jenis_sewa->label() }}</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Periode Tagihan</dt>
                    <dd class="col-sm-8 mb-2">{{ $tagihan->periode_tagihan->format('d/m/Y') }}</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Masa Sewa</dt>
                    <dd class="col-sm-8 mb-2">
                        {{ $detail->tgl_checkin->format('d/m/Y') }} &ndash; {{ $detail->tgl_checkout->format('d/m/Y') }}
                    </dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Tanggal Terbit</dt>
                    <dd class="col-sm-8 mb-2">{{ $tagihan->tgl_tagihan->format('d/m/Y') }}</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-0">Jatuh Tempo</dt>
                    <dd class="col-sm-8 mb-0">{{ $tagihan->jatuh_tempo->format('d/m/Y') }}</dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-body p-4">
                <div class="label-mono mb-3">Ringkasan Pembayaran</div>

                <dl class="row mb-0" style="font-size:.9375rem">
                    <dt class="col-6 text-secondary fw-normal mb-2">Nominal Tagihan</dt>
                    <dd class="col-6 mb-2 fw-semibold text-end">
                        {{ \App\Models\Kamar::formatRupiah($tagihan->nominal_tagihan) }}
                    </dd>

                    <dt class="col-6 text-secondary fw-normal mb-2">Total Dibayar</dt>
                    <dd class="col-6 mb-2 text-end">
                        {{ \App\Models\Kamar::formatRupiah($totalDibayar) }}
                    </dd>

                    <dt class="col-6 text-secondary fw-normal mb-0">Sisa Tagihan</dt>
                    <dd class="col-6 mb-0 fw-semibold text-end">
                        {{ \App\Models\Kamar::formatRupiah($sisaTagihan) }}
                    </dd>
                </dl>

                <hr class="my-3">

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <span class="text-secondary" style="font-size:.875rem">Status Tagihan</span>
                    <x-badge-status :status="$status" />
                </div>
            </div>
        </div>
    </div>
</div>

@if (! $tagihan->sudahLunas())
    <div class="card mt-4">
        <div class="card-body p-4">
            <div class="label-mono mb-2">Pembayaran Online</div>
            <div class="alert alert-light border mb-0 py-3 px-3 text-secondary" style="font-size:.875rem">
                Pembayaran online belum tersedia. Silakan hubungi Pengelola Kost untuk informasi pembayaran.
            </div>
        </div>
    </div>
@endif
@endsection
