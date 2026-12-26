@extends('layouts.app')

@section('title', 'Detail Check-in')

@section('breadcrumb')
    Beranda /
    <a href="{{ route('penghuni.checkin.index') }}" class="text-decoration-none text-secondary">Pengajuan Check-in</a> /
    <span class="fw-medium text-dark">{{ $detail->kamar->no_kamar }}</span>
@endsection

@section('content')
<div class="app-page-head">
    <div class="app-page-head-copy">
        <div class="app-page-title-row">
            <h1 class="app-page-title">Kamar {{ $detail->kamar->no_kamar }}</h1>
            @if ($detail->status_pengajuan_checkin !== null)
                <x-badge-status :status="$detail->status_pengajuan_checkin" />
            @endif
        </div>
        <p class="app-text-body text-secondary mb-0">
            {{ $detail->kamar->tipe }} &middot; {{ $detail->jenis_sewa->label() }}
        </p>
    </div>

    <div class="app-action-buttons">
        <a href="{{ route('penghuni.checkin.index') }}" class="btn btn-outline-nestora">Kembali</a>
    </div>
</div>

<div class="row g-3 g-lg-4">
    <div class="col-12 col-lg-7">
        <div class="card card-elevated h-100">
            <div class="card-body app-card-body">
                <div class="label-mono mb-3">Informasi Masa Sewa</div>

                <dl class="row app-dl app-detail-text mb-0">
                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Nomor Pemesanan</dt>
                    <dd class="col-12 col-sm-8 fw-semibold mb-3 mb-sm-2">#{{ $detail->id_pemesanan }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Kamar</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2">{{ $detail->kamar->no_kamar }} ({{ $detail->kamar->tipe }})</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Jenis Sewa</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2">{{ $detail->jenis_sewa->label() }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Rencana Check-in</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2">{{ $detail->tgl_checkin->format('d/m/Y') }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Rencana Check-out</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2">{{ $detail->tgl_checkout->format('d/m/Y') }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Status Pemesanan</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2"><x-badge-status :status="$detail->pemesanan->status_pemesanan" /></dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Status Masa Sewa</dt>
                    <dd class="col-12 col-sm-8 mb-0">
                        @if ($detail->status_sewa !== null)
                            <x-badge-status :status="$detail->status_sewa" />
                        @else
                            <span class="text-secondary">Belum diproses</span>
                        @endif
                    </dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card card-elevated h-100">
            <div class="card-body app-card-body">
                <div class="label-mono mb-3">Status Pengajuan Check-in</div>

                @if ($detail->status_pengajuan_checkin === null)
                    <p class="app-text-meta text-secondary mb-3">
                        Masa sewa ini belum diajukan untuk check-in.
                    </p>
                @else
                    <div class="mb-3">
                        <x-badge-status :status="$detail->status_pengajuan_checkin" />
                    </div>

                    <dl class="row app-dl app-text-meta mb-0">
                        <dt class="col-6 text-secondary fw-normal mb-2">Tanggal Pengajuan</dt>
                        <dd class="col-6 mb-2">{{ $detail->tgl_pengajuan_checkin?->format('d/m/Y') ?? '-' }}</dd>

                        <dt class="col-6 text-secondary fw-normal mb-0">Tanggal Verifikasi</dt>
                        <dd class="col-6 mb-0">{{ $detail->tglVerifikasiCheckinWib()?->format('d/m/Y H:i') ?? '-' }}</dd>
                    </dl>
                @endif

                @if ($detail->status_pengajuan_checkin === \App\Enums\StatusPengajuan::Ditolak)
                    <div class="alert alert-light border mt-3 mb-0 py-2 px-3 app-text-meta">
                        <div class="label-mono mb-1">Alasan Penolakan</div>
                        {{ $detail->alasan_penolakan_checkin ?? '-' }}
                    </div>
                @endif

                @if ($detail->status_pengajuan_checkin === \App\Enums\StatusPengajuan::Disetujui)
                    <div class="alert alert-success mt-3 mb-0 py-2 px-3 app-text-meta">
                        Check-in disetujui. Anda sudah dapat menempati kamar ini.
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="card card-elevated mt-3 mt-lg-4">
    <div class="card-body app-card-body">
        <div class="label-mono mb-3">Aksi</div>

        @if ($bolehAjukan)
            <p class="app-text-meta text-secondary mb-3">
                Ajukan check-in untuk kamar ini. Pengajuan akan diverifikasi oleh Pengelola Kost.
            </p>
            <form method="POST" action="{{ route('penghuni.checkin.ajukan', $detail) }}">
                @csrf
                <button type="submit" class="btn btn-nestora app-mobile-btn w-100 w-sm-auto">Ajukan Check-in</button>
            </form>
        @elseif ($detail->status_pengajuan_checkin === \App\Enums\StatusPengajuan::Menunggu)
            <p class="app-text-meta mb-0">
                Menunggu Verifikasi Pengelola Kost. Anda akan menerima notifikasi setelah keputusan dibuat.
            </p>
        @elseif ($detail->status_pengajuan_checkin === \App\Enums\StatusPengajuan::Disetujui)
            <p class="app-text-meta mb-0">
                Check-in sudah disetujui. Masa sewa berstatus Aktif.
            </p>
        @else
            <p class="text-secondary app-text-meta mb-0">
                Pengajuan check-in belum dapat dilakukan pada kondisi atau jadwal saat ini.
                Hubungi Pengelola Kost bila Anda memerlukan bantuan.
            </p>
        @endif
    </div>
</div>

@if ($notifikasi->isNotEmpty())
    <div class="card card-elevated mt-3 mt-lg-4">
        <div class="card-body app-card-body">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div class="label-mono">Notifikasi Hasil Check-in</div>
                <a href="{{ route('penghuni.notifikasi.index') }}" class="btn btn-sm btn-outline-nestora">Semua Notifikasi</a>
            </div>
            <ul class="app-notif-list">
                @foreach ($notifikasi as $item)
                    <li class="app-notif-item {{ $item->sudah_dibaca ? '' : 'is-unread' }}">
                        <div>{{ $item->pesan }}</div>
                        <div class="app-text-caption">
                            {{ $item->tglKirimWib()?->format('d/m/Y H:i') ?? '-' }}
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
@endif
@endsection
