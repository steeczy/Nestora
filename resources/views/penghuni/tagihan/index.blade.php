@extends('layouts.app')

@section('title', 'Tagihan Saya')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Tagihan Saya</span>
@endsection

@section('content')
<div class="app-page-head">
    <div class="app-page-head-copy">
        <h1 class="app-page-title">Tagihan Saya</h1>
        <p class="app-text-body text-secondary mb-0">
            Daftar tagihan sewa yang terhubung dengan akun Anda.
        </p>
    </div>
</div>

@if ($daftar->isEmpty())
    <div class="card card-elevated">
        <div class="card-body app-empty-state">
            <div class="app-empty-icon mx-auto mb-3">T</div>
            <h2 class="h5 fw-semibold mb-1">Belum ada tagihan.</h2>
            <p class="app-text-meta text-secondary mb-0">
                Tagihan sewa akan muncul di sini setelah diterbitkan Pengelola Kost.
            </p>
        </div>
    </div>
@else
    {{-- Desktop: tabel mulai ≥992px (7 kolom) --}}
    <div class="card card-elevated d-none d-lg-block">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th scope="col" class="label-mono py-3 px-4 border-bottom">Kamar</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Periode Tagihan</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Nominal</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Tanggal Terbit</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Jatuh Tempo</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Status</th>
                        <th scope="col" class="label-mono py-3 px-4 border-bottom text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($daftar as $item)
                        @php($detail = $item->detailPemesanan)
                        <tr>
                            <td class="px-4 py-3">
                                <div class="fw-semibold">{{ $detail->kamar->no_kamar }}</div>
                                <div class="app-text-caption">{{ $detail->kamar->tipe }}</div>
                            </td>
                            <td class="px-3 py-3 app-text-meta">{{ $item->periode_tagihan->format('d/m/Y') }}</td>
                            <td class="px-3 py-3 fw-semibold app-text-meta">{{ \App\Models\Kamar::formatRupiah($item->nominal_tagihan) }}</td>
                            <td class="px-3 py-3 app-text-meta">{{ $item->tgl_tagihan->format('d/m/Y') }}</td>
                            <td class="px-3 py-3 app-text-meta">{{ $item->jatuh_tempo->format('d/m/Y') }}</td>
                            <td class="px-3 py-3"><x-badge-status :status="$item->statusTampilan()" /></td>
                            <td class="px-4 py-3 text-end">
                                <a href="{{ route('penghuni.tagihan.show', $item) }}"
                                   class="btn btn-sm btn-outline-nestora">Detail</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Mobile/tablet: kartu tagihan vertikal --}}
    <div class="app-mobile-list d-lg-none">
        @foreach ($daftar as $item)
            @php($detail = $item->detailPemesanan)
            <article class="app-mobile-card">
                <div class="app-mobile-card-head">
                    <div>
                        <div class="app-mobile-card-sub">Periode Tagihan</div>
                        <h2 class="app-mobile-card-title">{{ $item->periode_tagihan->format('d/m/Y') }}</h2>
                    </div>
                    <x-badge-status :status="$item->statusTampilan()" />
                </div>

                <div>
                    <div class="app-mobile-card-sub">Nominal Tagihan</div>
                    <div class="app-mobile-amount">{{ \App\Models\Kamar::formatRupiah($item->nominal_tagihan) }}</div>
                </div>

                <dl class="app-kv-list">
                    <div class="app-kv-row">
                        <dt>Kamar</dt>
                        <dd>{{ $detail->kamar->no_kamar }} ({{ $detail->kamar->tipe }})</dd>
                    </div>
                    <div class="app-kv-row">
                        <dt>Tanggal Terbit</dt>
                        <dd>{{ $item->tgl_tagihan->format('d/m/Y') }}</dd>
                    </div>
                    <div class="app-kv-row">
                        <dt>Jatuh Tempo</dt>
                        <dd>{{ $item->jatuh_tempo->format('d/m/Y') }}</dd>
                    </div>
                </dl>

                <a href="{{ route('penghuni.tagihan.show', $item) }}" class="btn btn-outline-nestora app-mobile-btn">Detail</a>
            </article>
        @endforeach
    </div>

    <div class="mt-3">
        {{ $daftar->links() }}
    </div>
@endif
@endsection
