@extends('layouts.app')

@section('title', 'Tagihan Sewa')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Tagihan Sewa</span>
@endsection

@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 fw-semibold mb-1">Tagihan Sewa</h1>
        <p class="text-secondary mb-0" style="font-size:.875rem">
            Buat tagihan periode berjalan untuk seluruh masa sewa yang sedang aktif.
        </p>
    </div>

    <form method="POST" action="{{ route('pengelola.tagihan.buat') }}">
        @csrf
        <button type="submit" class="btn btn-nestora">Buat Tagihan Periode Ini</button>
    </form>
</div>

@if (session('ringkasan_tagihan'))
    @php($ringkasan = session('ringkasan_tagihan'))
    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6">
            <div class="card h-100">
                <div class="card-body p-3">
                    <div class="label-mono mb-1">Berhasil Dibuat</div>
                    <div class="h4 fw-semibold mb-0">{{ $ringkasan['dibuat'] ?? 0 }}</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6">
            <div class="card h-100">
                <div class="card-body p-3">
                    <div class="label-mono mb-1">Dilewati (Sudah Ada)</div>
                    <div class="h4 fw-semibold mb-0">{{ $ringkasan['dilewati'] ?? 0 }}</div>
                </div>
            </div>
        </div>
    </div>
@endif

@if ($daftar->isEmpty())
    <div class="card">
        <div class="card-body text-center py-5 px-4">
            <div class="brand-mark mx-auto mb-3" style="background:var(--nestora-sage-soft);color:var(--nestora-sage-deep)">T</div>
            <h2 class="h5 fw-semibold mb-1">Belum ada tagihan.</h2>
            <p class="text-secondary mb-0" style="font-size:.875rem">
                Tekan tombol Buat Tagihan Periode Ini untuk menerbitkan tagihan masa sewa aktif.
            </p>
        </div>
    </div>
@else
    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="label-mono py-3 px-4 border-bottom">Penghuni</th>
                        <th class="label-mono py-3 px-3 border-bottom">Kamar</th>
                        <th class="label-mono py-3 px-3 border-bottom">Jenis Sewa</th>
                        <th class="label-mono py-3 px-3 border-bottom">Periode</th>
                        <th class="label-mono py-3 px-3 border-bottom">Nominal</th>
                        <th class="label-mono py-3 px-3 border-bottom">Dibayar</th>
                        <th class="label-mono py-3 px-3 border-bottom">Sisa</th>
                        <th class="label-mono py-3 px-3 border-bottom">Tanggal Terbit</th>
                        <th class="label-mono py-3 px-3 border-bottom">Jatuh Tempo</th>
                        <th class="label-mono py-3 px-3 border-bottom">Status</th>
                        <th class="label-mono py-3 px-4 border-bottom text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($daftar as $item)
                        @php($detail = $item->detailPemesanan)
                        @php($pemesanan = $detail->pemesanan)
                        <tr>
                            <td class="px-4 py-3">
                                <div style="font-size:.875rem">{{ $pemesanan->user?->name ?? $pemesanan->nama_pemesan }}</div>
                                <div class="text-secondary" style="font-size:.8125rem">{{ $pemesanan->no_hp_pemesan }}</div>
                            </td>
                            <td class="px-3 py-3">
                                <div class="fw-semibold">{{ $detail->kamar->no_kamar }}</div>
                                <div class="text-secondary" style="font-size:.8125rem">{{ $detail->kamar->tipe }}</div>
                            </td>
                            <td class="px-3 py-3" style="font-size:.875rem">{{ $detail->jenis_sewa->label() }}</td>
                            <td class="px-3 py-3" style="font-size:.875rem">{{ $item->periode_tagihan->format('d/m/Y') }}</td>
                            <td class="px-3 py-3 fw-semibold" style="font-size:.875rem">
                                {{ \App\Models\Kamar::formatRupiah($item->nominal_tagihan) }}
                            </td>
                            <td class="px-3 py-3" style="font-size:.875rem">
                                {{ \App\Models\Kamar::formatRupiah($item->totalDibayar()) }}
                            </td>
                            <td class="px-3 py-3 fw-semibold" style="font-size:.875rem">
                                {{ \App\Models\Kamar::formatRupiah($item->sisaTagihan()) }}
                            </td>
                            <td class="px-3 py-3" style="font-size:.875rem">{{ $item->tgl_tagihan->format('d/m/Y') }}</td>
                            <td class="px-3 py-3" style="font-size:.875rem">{{ $item->jatuh_tempo->format('d/m/Y') }}</td>
                            <td class="px-3 py-3">
                                <x-badge-status :status="$item->statusTampilan()" />
                            </td>
                            <td class="px-4 py-3 text-end">
                                @if ($item->sudahLunas())
                                    <span class="text-secondary" style="font-size:.8125rem">Lunas</span>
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
                                            <label class="form-label mb-1" style="font-size:.8125rem"
                                                   for="tgl_bayar-{{ $item->id_tagihan }}">Tanggal Bayar</label>
                                            <input type="date" class="form-control form-control-sm"
                                                   id="tgl_bayar-{{ $item->id_tagihan }}" name="tgl_bayar"
                                                   value="{{ today('Asia/Jakarta')->toDateString() }}"
                                                   max="{{ today('Asia/Jakarta')->toDateString() }}" required>
                                        </div>
                                        <div class="col-12 col-sm-3">
                                            <label class="form-label mb-1" style="font-size:.8125rem"
                                                   for="jumlah-{{ $item->id_tagihan }}">Nominal Tunai</label>
                                            <input type="number" step="0.01" min="0.01" class="form-control form-control-sm"
                                                   id="jumlah-{{ $item->id_tagihan }}" name="jumlah_bayar"
                                                   value="{{ $item->sisaTagihan() }}" required>
                                        </div>
                                        <div class="col-12 col-sm-4">
                                            <div class="text-secondary mb-2" style="font-size:.8125rem">
                                                Metode: Tunai &middot; Sisa: {{ \App\Models\Kamar::formatRupiah($item->sisaTagihan()) }}
                                            </div>
                                            <button type="submit" class="btn btn-sm btn-nestora">Simpan Pembayaran</button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                        @endunless
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">
        {{ $daftar->links() }}
    </div>
@endif
@endsection
