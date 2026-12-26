@extends('layouts.app')

@section('title', 'Notifikasi')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Notifikasi</span>
@endsection

@section('content')
<div class="app-page-head">
    <div class="app-page-head-copy">
        <div class="label-mono mb-2">Pusat Notifikasi</div>
        <h1 class="app-page-title">Notifikasi</h1>
        <p class="app-text-body text-secondary mb-0">
            Semua kabar terbaru terkait reservasi, check-in, check-out, tagihan, dan pembayaran Anda.
        </p>
    </div>

    @if ($jumlahBelumDibaca > 0)
        <form method="POST" action="{{ route($prefixRoute.'.baca-semua') }}">
            @csrf
            <button type="submit" class="btn btn-outline-nestora app-mobile-btn">Tandai Semua Dibaca</button>
        </form>
    @endif
</div>

<div class="row g-3 mb-3 mb-sm-4">
    <div class="col-12 col-sm-6 col-lg-4">
        <div class="card card-elevated h-100">
            <div class="card-body p-3">
                <div class="label-mono mb-1">Belum Dibaca</div>
                <div class="app-stat-value mb-0">{{ $jumlahBelumDibaca }}</div>
                <div class="app-text-caption">Notifikasi yang menunggu Anda baca.</div>
            </div>
        </div>
    </div>
</div>

<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <span class="label-mono me-1">Filter</span>
    <a href="{{ route($prefixRoute.'.index') }}"
       class="btn btn-sm {{ $filter === 'semua' ? 'btn-nestora' : 'btn-outline-nestora' }}">Semua</a>
    <a href="{{ route($prefixRoute.'.index', ['filter' => 'belum']) }}"
       class="btn btn-sm {{ $filter === 'belum' ? 'btn-nestora' : 'btn-outline-nestora' }}">Belum Dibaca</a>
</div>

@if ($daftar->isEmpty())
    <div class="card card-elevated">
        <div class="card-body app-empty-state">
            <div class="app-empty-icon mx-auto mb-3">N</div>
            <h2 class="h5 fw-semibold mb-1">
                {{ $filter === 'belum' ? 'Tidak ada notifikasi belum dibaca.' : 'Belum ada notifikasi.' }}
            </h2>
            <p class="app-text-meta text-secondary mb-0">
                {{ $filter === 'belum'
                    ? 'Semua notifikasi Anda sudah dibaca.'
                    : 'Notifikasi terkait aktivitas Anda akan muncul di sini.' }}
            </p>
        </div>
    </div>
@else
    <div class="card card-elevated">
        <div class="card-body app-card-body">
            <ul class="app-notif-list">
                @foreach ($daftar as $item)
                    <li class="app-notif-item notif-item {{ $item->sudah_dibaca ? '' : 'is-unread' }}">
                        <div class="notif-item-head">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                @unless ($item->sudah_dibaca)
                                    <span class="notif-dot" aria-label="Belum dibaca"></span>
                                @endunless
                                <span class="label-mono">{{ $item->labelJenis() }}</span>
                                <span class="badge rounded-pill fw-medium {{ $item->badgeKanal() }}">
                                    {{ $item->kanal === 'dalam_sistem' ? 'Dalam sistem' : $item->kanal }}
                                </span>
                                <span class="badge rounded-pill fw-medium {{ $item->sudah_dibaca ? 'badge-soft-neutral' : 'badge-soft-sage' }}">
                                    {{ $item->sudah_dibaca ? 'Sudah dibaca' : 'Belum dibaca' }}
                                </span>
                            </div>
                            <div class="app-text-caption">
                                {{ $item->tglKirimWib()?->format('d/m/Y H:i') ?? '-' }}
                            </div>
                        </div>

                        <p class="app-text-meta mb-2">{{ $item->pesan }}</p>

                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <a href="{{ $tujuan[$item->id_notifikasi] }}"
                               class="btn btn-sm btn-outline-nestora">Buka Halaman</a>

                            @unless ($item->sudah_dibaca)
                                <form method="POST" action="{{ route($prefixRoute.'.baca', $item) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-nestora">Tandai Dibaca</button>
                                </form>
                            @endunless

                            @if ($item->status_pengiriman !== 'terkirim')
                                <span class="app-text-caption">Status pengiriman: {{ $item->status_pengiriman }}</span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            <div class="mt-3">
                {{ $daftar->links() }}
            </div>
        </div>
    </div>
@endif
@endsection
