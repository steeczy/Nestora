@extends('layouts.app')

@section('title', 'Tagihan Saya')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Tagihan Saya</span>
@endsection

@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 fw-semibold mb-1">Tagihan Saya</h1>
        <p class="text-secondary mb-0" style="font-size:.875rem">
            Daftar tagihan sewa yang terhubung dengan akun Anda.
        </p>
    </div>
</div>

@if ($daftar->isEmpty())
    <div class="card">
        <div class="card-body text-center py-5 px-4">
            <div class="brand-mark mx-auto mb-3" style="background:var(--nestora-sage-soft);color:var(--nestora-sage-deep)">T</div>
            <h2 class="h5 fw-semibold mb-1">Belum ada tagihan.</h2>
            <p class="text-secondary mb-0" style="font-size:.875rem">
                Tagihan sewa akan muncul di sini setelah diterbitkan Pengelola Kost.
            </p>
        </div>
    </div>
@else
    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="label-mono py-3 px-4 border-bottom">Kamar</th>
                        <th class="label-mono py-3 px-3 border-bottom">Periode Tagihan</th>
                        <th class="label-mono py-3 px-3 border-bottom">Nominal</th>
                        <th class="label-mono py-3 px-3 border-bottom">Tanggal Terbit</th>
                        <th class="label-mono py-3 px-3 border-bottom">Jatuh Tempo</th>
                        <th class="label-mono py-3 px-3 border-bottom">Status</th>
                        <th class="label-mono py-3 px-4 border-bottom text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($daftar as $item)
                        @php($detail = $item->detailPemesanan)
                        <tr>
                            <td class="px-4 py-3">
                                <div class="fw-semibold">{{ $detail->kamar->no_kamar }}</div>
                                <div class="text-secondary" style="font-size:.8125rem">{{ $detail->kamar->tipe }}</div>
                            </td>
                            <td class="px-3 py-3" style="font-size:.875rem">
                                {{ $item->periode_tagihan->format('d/m/Y') }}
                            </td>
                            <td class="px-3 py-3 fw-semibold" style="font-size:.875rem">
                                {{ \App\Models\Kamar::formatRupiah($item->nominal_tagihan) }}
                            </td>
                            <td class="px-3 py-3" style="font-size:.875rem">
                                {{ $item->tgl_tagihan->format('d/m/Y') }}
                            </td>
                            <td class="px-3 py-3" style="font-size:.875rem">
                                {{ $item->jatuh_tempo->format('d/m/Y') }}
                            </td>
                            <td class="px-3 py-3">
                                <x-badge-status :status="$item->statusTampilan()" />
                            </td>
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

    <div class="mt-3">
        {{ $daftar->links() }}
    </div>
@endif
@endsection
