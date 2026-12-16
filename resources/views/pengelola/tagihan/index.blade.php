@extends('layouts.app')

@section('title', 'Tagihan Sewa')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Tagihan Sewa</span>
@endsection

@section('content')
<div class="app-page-head">
    <div class="app-page-head-copy">
        <h1 class="app-page-title">Tagihan Sewa</h1>
        <p class="app-text-body text-secondary mb-0">
            Buat tagihan periode berjalan untuk seluruh masa sewa yang sedang aktif.
        </p>
    </div>

    <form method="POST" action="{{ route('pengelola.tagihan.buat') }}">
        @csrf
        <button type="submit" class="btn btn-nestora app-mobile-btn">Buat Tagihan Periode Ini</button>
    </form>
</div>

@if (session('ringkasan_tagihan'))
    @php($ringkasan = session('ringkasan_tagihan'))
    <div class="row g-3 mb-3 mb-sm-4">
        <div class="col-12 col-sm-6">
            <div class="card card-elevated h-100">
                <div class="card-body p-3">
                    <div class="label-mono mb-1">Berhasil Dibuat</div>
                    <div class="app-stat-value mb-0">{{ $ringkasan['dibuat'] ?? 0 }}</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6">
            <div class="card card-elevated h-100">
                <div class="card-body p-3">
                    <div class="label-mono mb-1">Dilewati (Sudah Ada)</div>
                    <div class="app-stat-value mb-0">{{ $ringkasan['dilewati'] ?? 0 }}</div>
                </div>
            </div>
        </div>
    </div>
@endif

@if ($daftar->isEmpty())
    <div class="card card-elevated">
        <div class="card-body app-empty-state">
            <div class="app-empty-icon mx-auto mb-3">T</div>
            <h2 class="h5 fw-semibold mb-1">Belum ada tagihan.</h2>
            <p class="app-text-meta text-secondary mb-0">
                Tekan tombol Buat Tagihan Periode Ini untuk menerbitkan tagihan masa sewa aktif.
            </p>
        </div>
    </div>
@else
    {{-- Desktop: tabel penuh mulai ≥1400px --}}
    <div class="card card-elevated d-none d-xxl-block">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th scope="col" class="label-mono py-3 px-4 border-bottom">Penghuni</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Kamar</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Jenis Sewa</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Periode</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Nominal</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Dibayar</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Sisa</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Tanggal Terbit</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Jatuh Tempo</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Status</th>
                        <th scope="col" class="label-mono py-3 px-4 border-bottom text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($daftar as $item)
                        @php($detail = $item->detailPemesanan)
                        @php($pemesanan = $detail->pemesanan)
                        <tr>
                            <td class="px-4 py-3">
                                <div class="app-text-meta">{{ $pemesanan->user?->name ?? $pemesanan->nama_pemesan }}</div>
                                <div class="app-text-caption">{{ $pemesanan->no_hp_pemesan }}</div>
                            </td>
                            <td class="px-3 py-3">
                                <div class="fw-semibold">{{ $detail->kamar->no_kamar }}</div>
                                <div class="app-text-caption">{{ $detail->kamar->tipe }}</div>
                            </td>
                            <td class="px-3 py-3 app-text-meta">{{ $detail->jenis_sewa->label() }}</td>
                            <td class="px-3 py-3 app-text-meta">{{ $item->periode_tagihan->format('d/m/Y') }}</td>
                            <td class="px-3 py-3 fw-semibold app-text-meta">
                                {{ \App\Models\Kamar::formatRupiah($item->nominal_tagihan) }}
                            </td>
                            <td class="px-3 py-3 app-text-meta">
                                {{ \App\Models\Kamar::formatRupiah($item->totalDibayar()) }}
                            </td>
                            <td class="px-3 py-3 fw-semibold app-text-meta">
                                {{ \App\Models\Kamar::formatRupiah($item->sisaTagihan()) }}
                            </td>
                            <td class="px-3 py-3 app-text-meta">{{ $item->tgl_tagihan->format('d/m/Y') }}</td>
                            <td class="px-3 py-3 app-text-meta">{{ $item->jatuh_tempo->format('d/m/Y') }}</td>
                            <td class="px-3 py-3">
                                <x-badge-status :status="$item->statusTampilan()" />
                            </td>
                            <td class="px-4 py-3 text-end">
                                @if ($item->sudahLunas())
                                    <span class="app-text-caption">Lunas</span>
                                @else
                                    <button class="btn btn-sm btn-outline-nestora" type="button"
                                            data-bs-toggle="collapse" data-bs-target="#bayar-{{ $item->id_tagihan }}"
                                            aria-expanded="false" aria-controls="bayar-{{ $item->id_tagihan }}">
                                        Catat Tunai
                                    </button>
                                @endif
                            </td>
                        </tr>
                        @unless ($item->sudahLunas())
                            <tr class="collapse" id="bayar-{{ $item->id_tagihan }}">
                                <td colspan="11" class="px-4 py-3 bg-light">
                                    <form method="POST" action="{{ route('pengelola.tagihan.bayar', $item) }}"
                                          class="row g-2 align-items-end">
                                        @csrf
                                        <div class="col-12 col-sm-3">
                                            <label class="form-label mb-1 app-text-meta"
                                                   for="tgl_bayar-{{ $item->id_tagihan }}">Tanggal Bayar</label>
                                            <input type="date" class="form-control form-control-sm"
                                                   id="tgl_bayar-{{ $item->id_tagihan }}" name="tgl_bayar"
                                                   value="{{ today('Asia/Jakarta')->toDateString() }}"
                                                   max="{{ today('Asia/Jakarta')->toDateString() }}" required>
                                        </div>
                                        <div class="col-12 col-sm-3">
                                            <label class="form-label mb-1 app-text-meta"
                                                   for="jumlah-{{ $item->id_tagihan }}">Nominal Tunai</label>
                                            <input type="number" step="0.01" min="0.01" class="form-control form-control-sm"
                                                   id="jumlah-{{ $item->id_tagihan }}" name="jumlah_bayar"
                                                   value="{{ $item->sisaTagihan() }}" required>
                                        </div>
                                        <div class="col-12 col-sm-4">
                                            <div class="text-secondary mb-2 app-text-meta">
                                                Metode: Tunai &middot; Sisa: {{ \App\Models\Kamar::formatRupiah($item->sisaTagihan()) }}
                                            </div>
                                            <button type="submit" class="btn btn-sm btn-nestora">Simpan Pembayaran</button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                        @endunless
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Mobile/tablet: kartu tagihan vertikal --}}
    <div class="app-mobile-list d-xxl-none">
        @foreach ($daftar as $item)
            @php($detail = $item->detailPemesanan)
            @php($pemesanan = $detail->pemesanan)
            <article class="app-mobile-card">
                <div class="app-mobile-card-head">
                    <div>
                        <h2 class="app-mobile-card-title">{{ $pemesanan->user?->name ?? $pemesanan->nama_pemesan }}</h2>
                        <div class="app-mobile-card-sub">{{ $pemesanan->no_hp_pemesan }}</div>
                        <div class="app-mobile-card-sub">Kamar {{ $detail->kamar->no_kamar }} &middot; {{ $detail->kamar->tipe }}</div>
                    </div>
                    <x-badge-status :status="$item->statusTampilan()" />
                </div>

                <div>
                    <div class="app-mobile-card-sub">Nominal Tagihan &middot; Periode {{ $item->periode_tagihan->format('d/m/Y') }}</div>
                    <div class="app-mobile-amount">{{ \App\Models\Kamar::formatRupiah($item->nominal_tagihan) }}</div>
                </div>

                <dl class="app-kv-list">
                    <div class="app-kv-row">
                        <dt>Jenis Sewa</dt>
                        <dd>{{ $detail->jenis_sewa->label() }}</dd>
                    </div>
                    <div class="app-kv-row">
                        <dt>Dibayar</dt>
                        <dd>{{ \App\Models\Kamar::formatRupiah($item->totalDibayar()) }}</dd>
                    </div>
                    <div class="app-kv-row">
                        <dt>Sisa</dt>
                        <dd class="fw-semibold">{{ \App\Models\Kamar::formatRupiah($item->sisaTagihan()) }}</dd>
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

                @if ($item->sudahLunas())
                    <span class="btn btn-outline-nestora disabled app-mobile-btn" aria-disabled="true">Lunas</span>
                @else
                    <button class="btn btn-outline-nestora app-mobile-btn" type="button"
                            data-bs-toggle="collapse" data-bs-target="#bayar-mobile-{{ $item->id_tagihan }}"
                            aria-expanded="false" aria-controls="bayar-mobile-{{ $item->id_tagihan }}">
                        Catat Tunai
                    </button>
                    <div class="collapse" id="bayar-mobile-{{ $item->id_tagihan }}">
                        <form method="POST" action="{{ route('pengelola.tagihan.bayar', $item) }}"
                              class="app-mobile-pay d-flex flex-column gap-2">
                            @csrf
                            <div>
                                <label class="form-label mb-1 app-text-meta"
                                       for="tgl_bayar-mobile-{{ $item->id_tagihan }}">Tanggal Bayar</label>
                                <input type="date" class="form-control"
                                       id="tgl_bayar-mobile-{{ $item->id_tagihan }}" name="tgl_bayar"
                                       value="{{ today('Asia/Jakarta')->toDateString() }}"
                                       max="{{ today('Asia/Jakarta')->toDateString() }}" required>
                            </div>
                            <div>
                                <label class="form-label mb-1 app-text-meta"
                                       for="jumlah-mobile-{{ $item->id_tagihan }}">Nominal Tunai</label>
                                <input type="number" step="0.01" min="0.01" class="form-control"
                                       id="jumlah-mobile-{{ $item->id_tagihan }}" name="jumlah_bayar"
                                       value="{{ $item->sisaTagihan() }}" required>
                            </div>
                            <div class="text-secondary app-text-meta">
                                Metode: Tunai &middot; Sisa: {{ \App\Models\Kamar::formatRupiah($item->sisaTagihan()) }}
                            </div>
                            <button type="submit" class="btn btn-nestora w-100">Simpan Pembayaran</button>
                        </form>
                    </div>
                @endif
            </article>
        @endforeach
    </div>

    <div class="mt-3">
        {{ $daftar->links() }}
    </div>
@endif
@endsection
