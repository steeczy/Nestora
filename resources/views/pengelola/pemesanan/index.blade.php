@extends('layouts.app')

@section('title', 'Pengajuan Pemesanan')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Pengajuan Pemesanan</span>
@endsection

@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 fw-semibold mb-1">Pengajuan Pemesanan</h1>
        <p class="text-secondary mb-0" style="font-size:.875rem">
            Periksa pengajuan dari calon penghuni, lalu setujui atau tolak.
        </p>
    </div>
</div>

<div class="row g-3 mb-4">
    @foreach (\App\Enums\StatusPemesanan::cases() as $statusItem)
        <div class="col-12 col-sm-4">
            <a href="{{ route('pengelola.pemesanan.index', ['status' => $statusItem->value]) }}"
               class="card h-100 text-decoration-none text-reset">
                <div class="card-body p-3 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="label-mono mb-1">{{ $statusItem->label() }}</div>
                        <div class="h4 fw-semibold mb-0">{{ $ringkasan[$statusItem->value] ?? 0 }}</div>
                    </div>
                    <x-badge-status :status="$statusItem" />
                </div>
            </a>
        </div>
    @endforeach
</div>

<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <span class="label-mono me-1">Filter status</span>
    <a href="{{ route('pengelola.pemesanan.index', ['status' => 'semua']) }}"
       class="btn btn-sm {{ $status === null ? 'btn-nestora' : 'btn-outline-nestora' }}">Semua</a>
    @foreach (\App\Enums\StatusPemesanan::cases() as $statusItem)
        <a href="{{ route('pengelola.pemesanan.index', ['status' => $statusItem->value]) }}"
           class="btn btn-sm {{ $status === $statusItem ? 'btn-nestora' : 'btn-outline-nestora' }}">
            {{ $statusItem->label() }}
        </a>
    @endforeach
</div>

@if ($daftar->isEmpty())
    <div class="card">
        <div class="card-body text-center py-5 px-4">
            <div class="brand-mark mx-auto mb-3" style="background:var(--nestora-sage-soft);color:var(--nestora-sage-deep)">P</div>
            <h2 class="h5 fw-semibold mb-1">Belum ada pengajuan.</h2>
            <p class="text-secondary mb-0" style="font-size:.875rem">
                @if ($status === null)
                    Pengajuan dari calon penghuni akan muncul di sini.
                @else
                    Tidak ada pengajuan berstatus {{ $status->label() }} saat ini.
                @endif
            </p>
        </div>
    </div>
@else
    <div class="card d-none d-lg-block">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="label-mono py-3 px-4 border-bottom">Pengajuan</th>
                        <th class="label-mono py-3 px-3 border-bottom">Pemesan</th>
                        <th class="label-mono py-3 px-3 border-bottom">Tanggal</th>
                        <th class="label-mono py-3 px-3 border-bottom">Kamar</th>
                        <th class="label-mono py-3 px-3 border-bottom">Total</th>
                        <th class="label-mono py-3 px-3 border-bottom">Status</th>
                        <th class="label-mono py-3 px-4 border-bottom text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($daftar as $pemesanan)
                        <tr>
                            <td class="px-4 py-3">
                                <div class="fw-semibold">#{{ $pemesanan->getKey() }}</div>
                            </td>
                            <td class="px-3 py-3">
                                <div style="font-size:.875rem">{{ $pemesanan->nama_pemesan }}</div>
                                <div class="text-secondary" style="font-size:.8125rem">{{ $pemesanan->email_pemesan }}</div>
                            </td>
                            <td class="px-3 py-3" style="font-size:.875rem">
                                {{ $pemesanan->tgl_pemesanan->format('d M Y') }}
                            </td>
                            <td class="px-3 py-3" style="font-size:.875rem">
                                {{ $pemesanan->detail_count }} kamar
                            </td>
                            <td class="px-3 py-3" style="font-size:.875rem">
                                {{ \App\Models\Kamar::formatRupiah($pemesanan->total_harga) }}
                            </td>
                            <td class="px-3 py-3">
                                <x-badge-status :status="$pemesanan->status_pemesanan" />
                            </td>
                            <td class="px-4 py-3 text-end">
                                <a href="{{ route('pengelola.pemesanan.show', $pemesanan) }}"
                                   class="btn btn-sm btn-outline-nestora">Detail</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Mobile/tablet: kartu pengajuan vertikal --}}
    <div class="app-mobile-list d-lg-none">
        @foreach ($daftar as $pemesanan)
            <article class="app-mobile-card">
                <div class="app-mobile-card-head">
                    <div>
                        <h2 class="app-mobile-card-title">Pengajuan #{{ $pemesanan->getKey() }}</h2>
                        <div class="app-mobile-card-sub">{{ $pemesanan->nama_pemesan }}</div>
                        <div class="app-mobile-card-sub">{{ $pemesanan->email_pemesan }}</div>
                    </div>
                    <x-badge-status :status="$pemesanan->status_pemesanan" />
                </div>

                <dl class="app-kv-list">
                    <div class="app-kv-row">
                        <dt>Tanggal</dt>
                        <dd>{{ $pemesanan->tgl_pemesanan->format('d M Y') }}</dd>
                    </div>
                    <div class="app-kv-row">
                        <dt>Kamar</dt>
                        <dd>{{ $pemesanan->detail_count }} kamar</dd>
                    </div>
                    <div class="app-kv-row">
                        <dt>Total</dt>
                        <dd>{{ \App\Models\Kamar::formatRupiah($pemesanan->total_harga) }}</dd>
                    </div>
                </dl>

                <a href="{{ route('pengelola.pemesanan.show', $pemesanan) }}" class="btn btn-outline-nestora app-mobile-btn">Detail</a>
            </article>
        @endforeach
    </div>

    <div class="mt-3">
        {{ $daftar->links() }}
    </div>
@endif
@endsection
