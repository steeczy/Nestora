@extends('layouts.app')

@section('title', 'Portal Penghuni')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Portal Penghuni</span>
@endsection

@section('content')
<div class="app-page-head">
    <div class="app-page-head-copy">
        <h1 class="app-page-title">Selamat datang, {{ $penghuni->name }}.</h1>
        <p class="app-text-body text-secondary mb-0">
            Portal Penghuni Nestora. Kelola pengajuan check-in masa sewa Anda dari sini.
        </p>
    </div>
</div>

<div class="row g-3 g-lg-4">
    <div class="col-12 col-lg-7">
        <div class="card card-elevated h-100">
            <div class="card-body app-card-body">
                <div class="label-mono mb-3">Informasi Akun</div>

                <dl class="row app-dl app-detail-text mb-0">
                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Nama</dt>
                    <dd class="col-12 col-sm-8 fw-semibold mb-3 mb-sm-2">{{ $penghuni->name }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Email</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2">{{ $penghuni->email }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Nomor HP</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2">{{ $penghuni->no_hp ?? '-' }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Status Akun</dt>
                    <dd class="col-12 col-sm-8 mb-0">{{ $penghuni->status->label() }}</dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card card-elevated h-100">
            <div class="card-body app-card-body">
                <div class="label-mono mb-2">Pengajuan Check-in</div>
                <p class="app-text-meta text-secondary mb-3">
                    @if ($statusAktif)
                        Lihat masa sewa Anda dan ajukan check-in pada jadwal yang berlaku.
                    @else
                        Akun Anda belum aktif sehingga pengajuan check-in belum dapat dibuat.
                    @endif
                </p>
                <a href="{{ route('penghuni.checkin.index') }}" class="btn btn-nestora app-mobile-btn w-100">Buka Pengajuan Check-in</a>

                <hr class="my-3">

                <div class="label-mono mb-2">Pengajuan Check-out</div>
                <p class="app-text-meta text-secondary mb-3">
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

<div class="card card-elevated mt-3 mt-lg-4">
    <div class="card-body app-card-body">
        <div class="label-mono mb-3">Notifikasi Terbaru</div>

        @if ($notifikasi->isEmpty())
            <p class="app-text-meta text-secondary mb-0">
                Belum ada notifikasi hasil check-in.
            </p>
        @else
            <ul class="app-notif-list">
                @foreach ($notifikasi as $item)
                    <li class="app-notif-item">
                        <div>{{ $item->pesan }}</div>
                        <div class="app-text-caption">
                            {{ $item->tgl_kirim->format('d/m/Y H:i') }}
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
@endsection
