@extends('layouts.app')

@section('title', 'Riwayat Pembayaran')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Riwayat Pembayaran</span>
@endsection

@section('content')
<div class="riwayat-header">
    <h1 class="app-page-title mb-1">Riwayat Pembayaran</h1>
    <p class="app-text-body text-secondary riwayat-subtitle">
        Pantau transaksi pembayaran dan tagihan sewa milik akun Anda.
    </p>
</div>

@if ($daftar->isEmpty())
    <div class="card card-elevated">
        <div class="card-body app-empty-state">
            <div class="app-empty-icon mx-auto mb-3">R</div>
            <h2 class="h5 fw-semibold mb-1">Belum ada riwayat pembayaran.</h2>
            <p class="app-text-meta text-secondary mb-0">
                Transaksi pembayaran akan muncul di sini setelah dicatat oleh Pengelola Kost.
            </p>
        </div>
    </div>
@else
    {{-- Desktop: tabel penuh mulai ≥1200px (area konten cukup untuk 9 kolom) --}}
    <div class="card card-elevated d-none d-xl-block">
        <div class="table-responsive">
            <table class="table riwayat-penghuni-table">
                <thead>
                    <tr>
                        <th scope="col" class="label-mono">Kamar</th>
                        <th scope="col" class="label-mono">Periode Tagihan</th>
                        <th scope="col" class="label-mono">Nominal Tagihan</th>
                        <th scope="col" class="label-mono">Tanggal Bayar</th>
                        <th scope="col" class="label-mono">Jumlah Pembayaran</th>
                        <th scope="col" class="label-mono">Metode</th>
                        <th scope="col" class="label-mono">Status Transaksi</th>
                        <th scope="col" class="label-mono">Status Tagihan</th>
                        <th scope="col" class="label-mono text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($daftar as $transaksi)
                        @php($tagihan = $transaksi->tagihan)
                        @php($detail = $tagihan->detailPemesanan)
                        @php($tglTampil = $transaksi->tgl_bayar?->format('d/m/Y') ?? ($transaksi->getRawOriginal('status_transaksi') === \App\Enums\StatusTransaksiPembayaran::Pending->value ? 'Menunggu Pembayaran' : '—'))
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $detail->kamar->no_kamar }}</div>
                                <div class="app-text-caption text-secondary">{{ $detail->kamar->tipe }}</div>
                            </td>
                            <td class="app-text-meta">{{ $tagihan->periode_tagihan->format('d/m/Y') }}</td>
                            <td class="app-text-meta">{{ \App\Models\Kamar::formatRupiah($tagihan->nominal_tagihan) }}</td>
                            <td class="app-text-meta">{{ $tglTampil }}</td>
                            <td class="app-text-meta riwayat-tx-amount">{{ \App\Models\Kamar::formatRupiah($transaksi->getRawOriginal('jumlah_bayar')) }}</td>
                            <td class="app-text-meta">{{ \App\Support\LabelPembayaran::metode($transaksi) }}</td>
                            <td class="app-text-meta">{{ \App\Support\LabelPembayaran::statusTransaksi($transaksi) }}</td>
                            <td><x-badge-status :status="$tagihan->statusTampilan()" /></td>
                            <td class="text-end">
                                <a href="{{ route('penghuni.tagihan.show', $tagihan) }}" class="btn btn-sm btn-outline-nestora">Detail</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Tablet & mobile: kartu transaksi vertikal, satu kartu per transaksi --}}
    <div class="riwayat-penghuni-cards d-xl-none">
        @foreach ($daftar as $transaksi)
            @php($tagihan = $transaksi->tagihan)
            @php($detail = $tagihan->detailPemesanan)
            @php($labelStatus = \App\Support\LabelPembayaran::statusTransaksi($transaksi))
            @php($tglTampil = $transaksi->tgl_bayar?->format('d/m/Y') ?? ($transaksi->getRawOriginal('status_transaksi') === \App\Enums\StatusTransaksiPembayaran::Pending->value ? 'Menunggu Pembayaran' : '—'))
            <article class="riwayat-penghuni-card">
                <div class="riwayat-penghuni-card-head">
                    <div>
                        <div class="riwayat-penghuni-card-room">Kamar {{ $detail->kamar->no_kamar }}</div>
                        <div class="riwayat-penghuni-card-tipe">{{ $detail->kamar->tipe }}</div>
                        <div class="riwayat-penghuni-card-period">Periode {{ $tagihan->periode_tagihan->format('d/m/Y') }}</div>
                    </div>
                    <x-badge-status :status="$tagihan->statusTampilan()" />
                </div>

                <div>
                    <div class="riwayat-summary-label">Jumlah Pembayaran</div>
                    <div class="riwayat-penghuni-card-amount">{{ \App\Models\Kamar::formatRupiah($transaksi->getRawOriginal('jumlah_bayar')) }}</div>
                </div>

                <dl class="riwayat-tx-card-grid">
                    <div>
                        <dt>Tanggal Bayar</dt>
                        <dd>{{ $tglTampil }}</dd>
                    </div>
                    <div>
                        <dt>Nominal Tagihan</dt>
                        <dd>{{ \App\Models\Kamar::formatRupiah($tagihan->nominal_tagihan) }}</dd>
                    </div>
                    <div>
                        <dt>Metode</dt>
                        <dd>{{ \App\Support\LabelPembayaran::metode($transaksi) }}</dd>
                    </div>
                    <div>
                        <dt>Status Transaksi</dt>
                        <dd>{{ $labelStatus }}</dd>
                    </div>
                </dl>

                <a href="{{ route('penghuni.tagihan.show', $tagihan) }}" class="btn btn-outline-nestora riwayat-penghuni-card-detail">Detail</a>
            </article>
        @endforeach
    </div>

    <div class="mt-3">{{ $daftar->links() }}</div>
@endif
@endsection
