@extends('layouts.app')

@section('title', 'Riwayat Pembayaran')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Riwayat Pembayaran</span>
@endsection

@section('content')
<div class="riwayat-header">
    <h1 class="app-page-title mb-1">Riwayat Pembayaran</h1>
    <p class="app-text-body text-secondary riwayat-subtitle">
        Telusuri riwayat tagihan dan transaksi pembayaran seluruh penghuni.
    </p>
</div>

<div class="card card-elevated riwayat-filter-card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('pengelola.riwayat-pembayaran.index') }}" class="row g-3 align-items-end">
            <div class="col-12 col-md-5">
                <label for="penghuni_id" class="label-section d-block mb-2">Filter Penghuni</label>
                <select name="penghuni_id" id="penghuni_id" class="form-select">
                    <option value="">Semua Penghuni</option>
                    @foreach ($pilihanPenghuni as $penghuni)
                        <option value="{{ $penghuni->id }}" @selected((string) $penghuniId === (string) $penghuni->id)>{{ $penghuni->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-auto">
                <div class="riwayat-filter-actions">
                    <button type="submit" class="btn btn-nestora">Terapkan</button>
                    @if ($penghuniId !== null && $penghuniId !== '')
                        <a href="{{ route('pengelola.riwayat-pembayaran.index') }}" class="btn btn-outline-nestora">Reset</a>
                    @endif
                </div>
            </div>
        </form>
    </div>
</div>

@if ($daftar->isEmpty())
    <div class="card card-elevated">
        <div class="card-body app-empty-state">
            <div class="app-empty-icon mx-auto mb-3">R</div>
            <h2 class="h5 fw-semibold mb-1">Belum ada riwayat tagihan.</h2>
            <p class="app-text-meta text-secondary mb-0">Tagihan dan transaksi pembayaran akan muncul di sini setelah diterbitkan atau dicatat Pengelola.</p>
        </div>
    </div>
@else
    <div class="d-flex flex-column gap-3">
        @foreach ($daftar as $item)
            @php
                $detail = $item->detailPemesanan;
                $pemesanan = $detail->pemesanan;
                $namaPenghuni = $pemesanan->user?->name ?? $pemesanan->nama_pemesan;
                $akunBelumTerhubung = $pemesanan->id_user === null;
            @endphp
            <article class="card card-elevated riwayat-bill-card">
                <div class="card-body">
                    <div class="riwayat-bill-head">
                        <div class="riwayat-bill-identity">
                            <div class="riwayat-bill-name-row">
                                <h2 class="riwayat-bill-name">{{ $namaPenghuni }}</h2>
                                @if ($akunBelumTerhubung)
                                    <span class="badge rounded-pill fw-medium badge-soft-beige">Akun belum terhubung</span>
                                @endif
                                <x-badge-status :status="$item->statusTampilan()" />
                            </div>
                            <div class="riwayat-bill-room">Kamar {{ $detail->kamar->no_kamar }} ({{ $detail->kamar->tipe }})</div>
                            <dl class="riwayat-bill-meta">
                                <div>
                                    <dt>Periode</dt>
                                    <dd>{{ $item->periode_tagihan->format('d/m/Y') }}</dd>
                                </div>
                                <div>
                                    <dt>Tanggal Terbit</dt>
                                    <dd>{{ $item->tgl_tagihan->format('d/m/Y') }}</dd>
                                </div>
                                <div>
                                    <dt>Jatuh Tempo</dt>
                                    <dd>{{ $item->jatuh_tempo->format('d/m/Y') }}</dd>
                                </div>
                            </dl>
                        </div>
                    </div>

                    <div class="riwayat-summary-grid">
                        <div class="riwayat-summary-item">
                            <span class="riwayat-summary-label">Nominal Tagihan</span>
                            <span class="riwayat-summary-value">{{ \App\Models\Kamar::formatRupiah($item->nominal_tagihan) }}</span>
                        </div>
                        <div class="riwayat-summary-item">
                            <span class="riwayat-summary-label">Total Dibayar (Berhasil)</span>
                            <span class="riwayat-summary-value">{{ \App\Models\Kamar::formatRupiah($item->totalDibayar()) }}</span>
                        </div>
                        <div class="riwayat-summary-item">
                            <span class="riwayat-summary-label">Sisa Tagihan</span>
                            <span class="riwayat-summary-value is-primary">{{ \App\Models\Kamar::formatRupiah($item->sisaTagihan()) }}</span>
                        </div>
                    </div>

                    @if ($item->pembayaran->isEmpty())
                        <p class="riwayat-tx-inline-empty">Belum ada transaksi pembayaran untuk tagihan ini.</p>
                    @else
                        <div class="riwayat-tx-heading">Transaksi Pembayaran</div>

                        <div class="table-responsive d-none d-lg-block">
                            <table class="table table-sm riwayat-tx-table">
                                <thead>
                                    <tr>
                                        <th scope="col" class="label-mono px-3">Tanggal Pembayaran</th>
                                        <th scope="col" class="label-mono px-3">Jumlah Pembayaran</th>
                                        <th scope="col" class="label-mono px-3">Metode</th>
                                        <th scope="col" class="label-mono px-3">Status Transaksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($item->pembayaran as $transaksi)
                                        @php($labelStatus = \App\Support\LabelPembayaran::statusTransaksi($transaksi))
                                        @php($tglTampil = $transaksi->tgl_bayar?->format('d/m/Y') ?? ($transaksi->getRawOriginal('status_transaksi') === \App\Enums\StatusTransaksiPembayaran::Pending->value ? 'Menunggu Pembayaran' : '—'))
                                        <tr>
                                            <td class="px-3 app-text-meta">{{ $tglTampil }}</td>
                                            <td class="px-3 app-text-meta riwayat-tx-amount">{{ \App\Models\Kamar::formatRupiah($transaksi->getRawOriginal('jumlah_bayar')) }}</td>
                                            <td class="px-3 app-text-meta">{{ \App\Support\LabelPembayaran::metode($transaksi) }}</td>
                                            <td class="px-3 app-text-meta">{{ $labelStatus }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="riwayat-tx-list d-lg-none">
                            @foreach ($item->pembayaran as $transaksi)
                                @php($labelStatus = \App\Support\LabelPembayaran::statusTransaksi($transaksi))
                                @php($tglTampil = $transaksi->tgl_bayar?->format('d/m/Y') ?? ($transaksi->getRawOriginal('status_transaksi') === \App\Enums\StatusTransaksiPembayaran::Pending->value ? 'Menunggu Pembayaran' : '—'))
                                <div class="riwayat-tx-card">
                                    <div class="riwayat-tx-card-top">
                                        <div>
                                            <div class="riwayat-tx-card-date">Tanggal Pembayaran</div>
                                            <div class="riwayat-tx-card-month">{{ $tglTampil }}</div>
                                        </div>
                                        <div class="text-end">
                                            <div class="riwayat-tx-card-date">Jumlah Pembayaran</div>
                                            <div class="riwayat-tx-card-amount">{{ \App\Models\Kamar::formatRupiah($transaksi->getRawOriginal('jumlah_bayar')) }}</div>
                                        </div>
                                    </div>
                                    <dl class="riwayat-tx-card-grid">
                                        <div>
                                            <dt>Metode</dt>
                                            <dd>{{ \App\Support\LabelPembayaran::metode($transaksi) }}</dd>
                                        </div>
                                        <div>
                                            <dt>Status Transaksi</dt>
                                            <dd>{{ $labelStatus }}</dd>
                                        </div>
                                    </dl>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
    <div class="mt-3">{{ $daftar->links() }}</div>
@endif
@endsection
