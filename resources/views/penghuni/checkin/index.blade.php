@extends('layouts.app')

@section('title', 'Pengajuan Check-in')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Pengajuan Check-in</span>
@endsection

@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 fw-semibold mb-1">Pengajuan Check-in</h1>
        <p class="text-secondary mb-0" style="font-size:.875rem">
            Pilih kamar yang sudah Anda pesan, lalu ajukan check-in pada jadwal yang berlaku.
        </p>
    </div>
</div>

@if ($notifikasi->isNotEmpty())
    <div class="card mb-4">
        <div class="card-body p-4">
            <div class="label-mono mb-3">Notifikasi Hasil Check-in</div>
            <ul class="list-unstyled mb-0 d-flex flex-column gap-2">
                @foreach ($notifikasi as $item)
                    <li class="border-start ps-3" style="font-size:.875rem">
                        <div>{{ $item->pesan }}</div>
                        <div class="text-secondary" style="font-size:.8125rem">
                            {{ $item->tgl_kirim->format('d/m/Y H:i') }}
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
            <div class="brand-mark mx-auto mb-3" style="background:var(--nestora-sage-soft);color:var(--nestora-sage-deep)">C</div>
            <h2 class="h5 fw-semibold mb-1">Belum ada masa sewa.</h2>
            <p class="text-secondary mb-0" style="font-size:.875rem">
                Masa sewa akan muncul di sini setelah pengajuan reservasi Anda disetujui Pengelola.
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
                        <th class="label-mono py-3 px-3 border-bottom">Jenis Sewa</th>
                        <th class="label-mono py-3 px-3 border-bottom">Check-in</th>
                        <th class="label-mono py-3 px-3 border-bottom">Check-out</th>
                        <th class="label-mono py-3 px-3 border-bottom">Status Masa Sewa</th>
                        <th class="label-mono py-3 px-3 border-bottom">Status</th>
                        <th class="label-mono py-3 px-4 border-bottom text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($daftar as $item)
                        <tr>
                            <td class="px-4 py-3">
                                <div class="fw-semibold">{{ $item->kamar->no_kamar }}</div>
                                <div class="text-secondary" style="font-size:.8125rem">{{ $item->kamar->tipe }}</div>
                            </td>
                            <td class="px-3 py-3" style="font-size:.875rem">{{ $item->jenis_sewa->label() }}</td>
                            <td class="px-3 py-3" style="font-size:.875rem">{{ $item->tgl_checkin->format('d/m/Y') }}</td>
                            <td class="px-3 py-3" style="font-size:.875rem">{{ $item->tgl_checkout->format('d/m/Y') }}</td>
                            <td class="px-3 py-3">
                                @if ($item->status_sewa !== null)
                                    <x-badge-status :status="$item->status_sewa" />
                                @else
                                    <span class="text-secondary" style="font-size:.875rem">-</span>
                                @endif
                            </td>
                            <td class="px-3 py-3">
                                <div class="d-flex flex-column gap-1">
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
@endif
@endsection
