@extends('layouts.app')

@section('title', 'Detail Check-in')

@section('breadcrumb')
    Beranda /
    <a href="{{ route('penghuni.checkin.index') }}" class="text-decoration-none text-secondary">Pengajuan Check-in</a> /
    <span class="fw-medium text-dark">{{ $detail->kamar->no_kamar }}</span>
@endsection

@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1">
            <h1 class="h3 fw-semibold mb-0">Kamar {{ $detail->kamar->no_kamar }}</h1>
            @if ($detail->status_pengajuan_checkin !== null)
                <x-badge-status :status="$detail->status_pengajuan_checkin" />
            @endif
        </div>
        <p class="text-secondary mb-0" style="font-size:.875rem">
            {{ $detail->kamar->tipe }} &middot; {{ $detail->jenis_sewa->label() }}
        </p>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('penghuni.checkin.index') }}" class="btn btn-outline-nestora">Kembali</a>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-body p-4">
                <div class="label-mono mb-3">Informasi Masa Sewa</div>

                <dl class="row mb-0" style="font-size:.9375rem">
                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Nomor Pemesanan</dt>
                    <dd class="col-sm-8 fw-semibold mb-2">#{{ $detail->id_pemesanan }}</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Kamar</dt>
                    <dd class="col-sm-8 mb-2">{{ $detail->kamar->no_kamar }} ({{ $detail->kamar->tipe }})</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Jenis Sewa</dt>
                    <dd class="col-sm-8 mb-2">{{ $detail->jenis_sewa->label() }}</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Rencana Check-in</dt>
                    <dd class="col-sm-8 mb-2">{{ $detail->tgl_checkin->format('d/m/Y') }}</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Rencana Check-out</dt>
                    <dd class="col-sm-8 mb-2">{{ $detail->tgl_checkout->format('d/m/Y') }}</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Status Pemesanan</dt>
                    <dd class="col-sm-8 mb-2"><x-badge-status :status="$detail->pemesanan->status_pemesanan" /></dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-0">Status Masa Sewa</dt>
                    <dd class="col-sm-8 mb-0">
                        @if ($detail->status_sewa !== null)
                            <x-badge-status :status="$detail->status_sewa" />
                        @else
                            <span class="text-secondary">Belum diproses</span>
                        @endif
                    </dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-body p-4">
                <div class="label-mono mb-3">Status Pengajuan Check-in</div>

                @if ($detail->status_pengajuan_checkin === null)
                    <p class="text-secondary mb-3" style="font-size:.875rem">
                        Masa sewa ini belum diajukan untuk check-in.
                    </p>
                @else
                    <div class="mb-3">
                        <x-badge-status :status="$detail->status_pengajuan_checkin" />
                    </div>

                    <dl class="row mb-0" style="font-size:.875rem">
                        <dt class="col-6 text-secondary fw-normal mb-2">Tanggal Pengajuan</dt>
                        <dd class="col-6 mb-2">{{ $detail->tgl_pengajuan_checkin?->format('d/m/Y') ?? '-' }}</dd>

                        <dt class="col-6 text-secondary fw-normal mb-0">Tanggal Verifikasi</dt>
                        <dd class="col-6 mb-0">{{ $detail->tgl_verifikasi_checkin?->format('d/m/Y H:i') ?? '-' }}</dd>
                    </dl>
                @endif

                @if ($detail->status_pengajuan_checkin === \App\Enums\StatusPengajuan::Ditolak)
                    <div class="alert alert-light border mt-3 mb-0 py-2 px-3" style="font-size:.8125rem">
                        <div class="label-mono mb-1">Alasan Penolakan</div>
                        {{ $detail->alasan_penolakan_checkin ?? '-' }}
                    </div>
                @endif

                @if ($detail->status_pengajuan_checkin === \App\Enums\StatusPengajuan::Disetujui)
                    <div class="alert alert-success mt-3 mb-0 py-2 px-3" style="font-size:.8125rem">
                        Check-in disetujui. Anda sudah dapat menempati kamar ini.
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="card mt-4">
    <div class="card-body p-4">
        <div class="label-mono mb-3">Aksi</div>

        @if ($bolehAjukan)
            <p class="text-secondary mb-3" style="font-size:.875rem">
                Ajukan check-in untuk kamar ini. Pengajuan akan diverifikasi oleh Pengelola Kost.
            </p>
            <form method="POST" action="{{ route('penghuni.checkin.ajukan', $detail) }}">
                @csrf
                <button type="submit" class="btn btn-nestora">Ajukan Check-in</button>
            </form>
        @elseif ($detail->status_pengajuan_checkin === \App\Enums\StatusPengajuan::Menunggu)
            <p class="mb-0" style="font-size:.875rem">
                Menunggu Verifikasi Pengelola Kost. Anda akan menerima notifikasi setelah keputusan dibuat.
            </p>
        @elseif ($detail->status_pengajuan_checkin === \App\Enums\StatusPengajuan::Disetujui)
            <p class="mb-0" style="font-size:.875rem">
                Check-in sudah disetujui. Masa sewa berstatus Aktif.
            </p>
        @else
            <p class="text-secondary mb-0" style="font-size:.875rem">
                Pengajuan check-in belum dapat dilakukan pada kondisi atau jadwal saat ini.
                Hubungi Pengelola Kost bila Anda memerlukan bantuan.
            </p>
        @endif
    </div>
</div>

@if ($notifikasi->isNotEmpty())
    <div class="card mt-4">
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
@endsection
