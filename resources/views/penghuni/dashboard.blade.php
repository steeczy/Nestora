@extends('layouts.app')

@section('title', 'Portal Penghuni')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Portal Penghuni</span>
@endsection

@section('content')
<section class="dash-welcome card-elevated mb-4">
    <div class="dash-welcome-inner">
        <div class="dash-welcome-avatar" aria-hidden="true">{{ strtoupper(mb_substr($penghuni->name, 0, 1)) }}</div>
        <div class="min-w-0">
            <div class="label-mono mb-2">Portal Penghuni</div>
            <h1 class="app-page-title mb-1">Selamat datang, {{ $penghuni->name }}</h1>
            <p class="app-text-body mb-0 dash-welcome-copy">
                Semua informasi terkait masa tinggal dan pengajuan Anda tersedia di sini.
            </p>
        </div>
    </div>
</section>

<section class="card card-elevated mb-4">
    <div class="card-body app-card-body">
        <div class="dash-section-head">
            <span class="dash-section-icon" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M5 20c1.5-4 4-6 7-6s5.5 2 7 6"/></svg>
            </span>
            <h2 class="label-mono mb-0">Informasi Akun</h2>
        </div>

        <dl class="dash-account-grid mb-0">
            <div class="dash-account-item">
                <dt>Nama</dt>
                <dd class="fw-semibold">{{ $penghuni->name }}</dd>
            </div>
            <div class="dash-account-item">
                <dt>Email</dt>
                <dd>{{ $penghuni->email }}</dd>
            </div>
            <div class="dash-account-item">
                <dt>Nomor HP</dt>
                <dd>{{ $penghuni->no_hp ?? '-' }}</dd>
            </div>
            <div class="dash-account-item">
                <dt>Status Akun</dt>
                <dd>
                    <span class="badge rounded-pill fw-medium {{ $statusAktif ? 'badge-soft-sage' : 'badge-soft-beige' }}">
                        {{ $penghuni->status->label() }}
                    </span>
                </dd>
            </div>
        </dl>
    </div>
</section>

<div class="row g-3 g-lg-4 mb-4">
    <div class="col-12 col-md-6">
        <div class="card card-elevated dash-process dash-process-checkin h-100">
            <div class="card-body app-card-body d-flex flex-column">
                <div class="dash-process-head">
                    <span class="dash-process-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="M10 17l5-5-5-5M15 12H4"/></svg>
                    </span>
                    <div>
                        <div class="label-mono mb-1">Check-in</div>
                        <h2 class="dash-process-title">Pengajuan Check-in</h2>
                    </div>
                </div>
                <p class="app-text-meta text-secondary mb-3 flex-grow-1">
                    @if ($statusAktif)
                        Lihat masa sewa Anda dan ajukan check-in pada jadwal yang berlaku.
                    @else
                        Akun Anda belum aktif sehingga pengajuan check-in belum dapat dibuat.
                    @endif
                </p>
                <a href="{{ route('penghuni.checkin.index') }}" class="btn btn-nestora app-mobile-btn w-100">Buka Pengajuan Check-in</a>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-6">
        <div class="card card-elevated dash-process dash-process-checkout h-100">
            <div class="card-body app-card-body d-flex flex-column">
                <div class="dash-process-head">
                    <span class="dash-process-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h3"/><path d="M14 17l5-5-5-5M19 12H8"/></svg>
                    </span>
                    <div>
                        <div class="label-mono mb-1">Check-out</div>
                        <h2 class="dash-process-title">Pengajuan Check-out</h2>
                    </div>
                </div>
                <p class="app-text-meta text-secondary mb-3 flex-grow-1">
                    @if ($statusAktif)
                        Ajukan check-out untuk masa sewa yang masih aktif.
                    @else
                        Akun Anda belum aktif sehingga pengajuan check-out belum dapat dibuat.
                    @endif
                </p>
                <a href="{{ route('penghuni.checkout.index') }}" class="btn btn-outline-nestora app-mobile-btn w-100">Buka Pengajuan Check-out</a>
            </div>
        </div>
    </div>
</div>

<section class="mb-4">
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
        <div>
            <h2 class="h5 fw-semibold mb-1">Akses Cepat</h2>
            <p class="app-text-meta text-secondary mb-0">Informasi tagihan dan pembayaran Anda.</p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-md-6">
            <a href="{{ route('penghuni.tagihan.index') }}" class="card card-elevated dash-quick card-body">
                <span class="dash-quick-icon" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v16H4z"/><path d="M8 9h8M8 13h5"/></svg>
                </span>
                <span class="dash-quick-title">Tagihan Saya</span>
                <span class="dash-quick-desc">Lihat daftar tagihan sewa dan detail pembayarannya.</span>
            </a>
        </div>
        <div class="col-12 col-md-6">
            <a href="{{ route('penghuni.riwayat-pembayaran.index') }}" class="card card-elevated dash-quick card-body">
                <span class="dash-quick-icon" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                </span>
                <span class="dash-quick-title">Riwayat Pembayaran</span>
                <span class="dash-quick-desc">Telusuri transaksi pembayaran yang tercatat untuk akun Anda.</span>
            </a>
        </div>
    </div>
</section>

<section class="card card-elevated">
    <div class="card-body app-card-body">
        <div class="dash-section-head">
            <span class="dash-section-icon" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 16V11a6 6 0 1 1 12 0v5l2 2H4z"/><path d="M10 20h4"/></svg>
            </span>
            <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 flex-grow-1">
                <div>
                    <h2 class="label-mono mb-0">Notifikasi Terbaru</h2>
                    <p class="app-text-caption mb-0">Kabar terbaru aktivitas akun Anda.</p>
                </div>
                <a href="{{ route('penghuni.notifikasi.index') }}" class="btn btn-sm btn-outline-nestora">Lihat Semua</a>
            </div>
        </div>

        @if ($notifikasi->isEmpty())
            <p class="app-text-meta text-secondary mb-0">
                Belum ada notifikasi terbaru.
            </p>
        @else
            <ul class="app-notif-list dash-notif-list">
                @foreach ($notifikasi as $item)
                    <li class="app-notif-item dash-notif-item {{ $item->sudah_dibaca ? '' : 'is-unread' }}">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <span class="label-mono">{{ $item->labelJenis() }}</span>
                            @unless ($item->sudah_dibaca)
                                <span class="badge rounded-pill badge-soft-sage">Belum dibaca</span>
                            @endunless
                        </div>
                        <div>{{ $item->pesan }}</div>
                        <div class="app-text-caption">
                            {{ $item->tglKirimWib()?->format('d/m/Y H:i') ?? '-' }}
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
@endsection
