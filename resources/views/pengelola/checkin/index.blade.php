@extends('layouts.app')

@section('title', 'Verifikasi Check-in')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Verifikasi Check-in</span>
@endsection

@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 fw-semibold mb-1">Verifikasi Check-in</h1>
        <p class="text-secondary mb-0" style="font-size:.875rem">
            Pengajuan check-in yang menunggu pemeriksaan Anda.
        </p>
    </div>
</div>

@if ($notifikasi->isNotEmpty())
    <div class="card card-elevated mb-4">
        <div class="card-body app-card-body">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div class="label-mono">Notifikasi Pengajuan Baru</div>
                <a href="{{ route('pengelola.notifikasi.index') }}" class="btn btn-sm btn-outline-nestora">Semua Notifikasi</a>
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
    <div class="card">
        <div class="card-body text-center py-5 px-4">
            <div class="brand-mark mx-auto mb-3" style="background:var(--nestora-sage-soft);color:var(--nestora-sage-deep)">V</div>
            <h2 class="h5 fw-semibold mb-1">Tidak ada pengajuan menunggu.</h2>
            <p class="text-secondary mb-0" style="font-size:.875rem">
                Pengajuan check-in dari penghuni akan muncul di sini.
            </p>
        </div>
    </div>
@else
    <div class="card d-none d-lg-block">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="label-mono py-3 px-4 border-bottom">Penghuni</th>
                        <th class="label-mono py-3 px-3 border-bottom">Kamar</th>
                        <th class="label-mono py-3 px-3 border-bottom">Jenis Sewa</th>
                        <th class="label-mono py-3 px-3 border-bottom">Check-in</th>
                        <th class="label-mono py-3 px-3 border-bottom">Check-out</th>
                        <th class="label-mono py-3 px-3 border-bottom">Diajukan</th>
                        <th class="label-mono py-3 px-3 border-bottom">Status</th>
                        <th class="label-mono py-3 px-4 border-bottom text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($daftar as $item)
                        <tr>
                            <td class="px-4 py-3">
                                <div style="font-size:.875rem">{{ $item->pemesanan->nama_pemesan }}</div>
                                <div class="text-secondary" style="font-size:.8125rem">{{ $item->pemesanan->no_hp_pemesan }}</div>
                            </td>
                            <td class="px-3 py-3">
                                <div class="fw-semibold">{{ $item->kamar->no_kamar }}</div>
                                <div class="text-secondary" style="font-size:.8125rem">{{ $item->kamar->tipe }}</div>
                            </td>
                            <td class="px-3 py-3" style="font-size:.875rem">{{ $item->jenis_sewa->label() }}</td>
                            <td class="px-3 py-3" style="font-size:.875rem">{{ $item->tgl_checkin->format('d/m/Y') }}</td>
                            <td class="px-3 py-3" style="font-size:.875rem">{{ $item->tgl_checkout->format('d/m/Y') }}</td>
                            <td class="px-3 py-3" style="font-size:.875rem">
                                {{ $item->tgl_pengajuan_checkin?->format('d/m/Y') ?? '-' }}
                            </td>
                            <td class="px-3 py-3">
                                <x-badge-status :status="$item->status_pengajuan_checkin" />
                            </td>
                            <td class="px-4 py-3 text-end">
                                <a href="{{ route('pengelola.checkin.show', $item) }}"
                                   class="btn btn-sm btn-outline-nestora">Detail</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Mobile/tablet: kartu check-in vertikal --}}
    <div class="app-mobile-list d-lg-none">
        @foreach ($daftar as $item)
            <article class="app-mobile-card">
                <div class="app-mobile-card-head">
                    <div>
                        <h2 class="app-mobile-card-title">{{ $item->pemesanan->nama_pemesan }}</h2>
                        <div class="app-mobile-card-sub">Kamar {{ $item->kamar->no_kamar }} &middot; {{ $item->kamar->tipe }}</div>
                        <div class="app-mobile-card-sub">{{ $item->pemesanan->no_hp_pemesan }}</div>
                    </div>
                    <x-badge-status :status="$item->status_pengajuan_checkin" />
                </div>

                <dl class="app-kv-list">
                    <div class="app-kv-row">
                        <dt>Jenis Sewa</dt>
                        <dd>{{ $item->jenis_sewa->label() }}</dd>
                    </div>
                    <div class="app-kv-row">
                        <dt>Check-in</dt>
                        <dd>{{ $item->tgl_checkin->format('d/m/Y') }}</dd>
                    </div>
                    <div class="app-kv-row">
                        <dt>Check-out</dt>
                        <dd>{{ $item->tgl_checkout->format('d/m/Y') }}</dd>
                    </div>
                    <div class="app-kv-row">
                        <dt>Diajukan</dt>
                        <dd>{{ $item->tgl_pengajuan_checkin?->format('d/m/Y') ?? '-' }}</dd>
                    </div>
                </dl>

                <a href="{{ route('pengelola.checkin.show', $item) }}" class="btn btn-outline-nestora app-mobile-btn">Detail</a>
            </article>
        @endforeach
    </div>
@endif
@endsection
