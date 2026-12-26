@extends('layouts.app')

@section('title', 'Pengajuan Check-in')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Pengajuan Check-in</span>
@endsection

@section('content')
<div class="app-page-head">
    <div class="app-page-head-copy">
        <h1 class="app-page-title">Pengajuan Check-in</h1>
        <p class="app-text-body text-secondary mb-0">
            Pilih kamar yang sudah Anda pesan, lalu ajukan check-in pada jadwal yang berlaku.
        </p>
    </div>
</div>

@if ($notifikasi->isNotEmpty())
    <div class="card card-elevated mb-3 mb-sm-4">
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

@if ($daftar->isEmpty())
    <div class="card card-elevated">
        <div class="card-body app-empty-state">
            <div class="app-empty-icon mx-auto mb-3">C</div>
            <h2 class="h5 fw-semibold mb-1">Belum ada masa sewa.</h2>
            <p class="app-text-meta text-secondary mb-0">
                Masa sewa akan muncul di sini setelah pengajuan reservasi Anda disetujui Pengelola.
            </p>
        </div>
    </div>
@else
    {{-- Desktop: tabel penuh mulai ≥1200px --}}
    <div class="card card-elevated d-none d-xl-block">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th scope="col" class="label-mono py-3 px-4 border-bottom">Kamar</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Jenis Sewa</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Check-in</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Check-out</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Status Masa Sewa</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Status</th>
                        <th scope="col" class="label-mono py-3 px-4 border-bottom text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($daftar as $item)
                        <tr>
                            <td class="px-4 py-3">
                                <div class="fw-semibold">{{ $item->kamar->no_kamar }}</div>
                                <div class="app-text-caption">{{ $item->kamar->tipe }}</div>
                            </td>
                            <td class="px-3 py-3 app-text-meta">{{ $item->jenis_sewa->label() }}</td>
                            <td class="px-3 py-3 app-text-meta">{{ $item->tgl_checkin->format('d/m/Y') }}</td>
                            <td class="px-3 py-3 app-text-meta">{{ $item->tgl_checkout->format('d/m/Y') }}</td>
                            <td class="px-3 py-3">
                                @if ($item->status_sewa !== null)
                                    <x-badge-status :status="$item->status_sewa" />
                                @else
                                    <span class="app-text-meta">-</span>
                                @endif
                            </td>
                            <td class="px-3 py-3">
                                <div class="d-flex flex-column gap-1 align-items-start">
                                    <x-badge-status :status="$item->pemesanan->status_pemesanan" />
                                    @if ($item->status_pengajuan_checkin !== null)
                                        <x-badge-status :status="$item->status_pengajuan_checkin" />
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 text-end">
                                <a href="{{ route('penghuni.checkin.show', $item) }}"
                                   class="btn btn-sm btn-outline-nestora">Detail</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Tablet & mobile: kartu vertikal --}}
    <div class="app-mobile-list d-xl-none">
        @foreach ($daftar as $item)
            <article class="app-mobile-card">
                <div class="app-mobile-card-head">
                    <div>
                        <h2 class="app-mobile-card-title">Kamar {{ $item->kamar->no_kamar }}</h2>
                        <div class="app-mobile-card-sub">{{ $item->kamar->tipe }} &middot; {{ $item->jenis_sewa->label() }}</div>
                    </div>
                    <div class="d-flex flex-wrap gap-1">
                        <x-badge-status :status="$item->pemesanan->status_pemesanan" />
                        @if ($item->status_pengajuan_checkin !== null)
                            <x-badge-status :status="$item->status_pengajuan_checkin" />
                        @endif
                    </div>
                </div>

                <dl class="app-kv-list">
                    <div class="app-kv-row">
                        <dt>Check-in</dt>
                        <dd>{{ $item->tgl_checkin->format('d/m/Y') }}</dd>
                    </div>
                    <div class="app-kv-row">
                        <dt>Check-out</dt>
                        <dd>{{ $item->tgl_checkout->format('d/m/Y') }}</dd>
                    </div>
                    <div class="app-kv-row">
                        <dt>Status Masa Sewa</dt>
                        <dd>
                            @if ($item->status_sewa !== null)
                                <x-badge-status :status="$item->status_sewa" />
                            @else
                                -
                            @endif
                        </dd>
                    </div>
                </dl>

                <a href="{{ route('penghuni.checkin.show', $item) }}" class="btn btn-outline-nestora app-mobile-btn">Detail</a>
            </article>
        @endforeach
    </div>
@endif
@endsection
