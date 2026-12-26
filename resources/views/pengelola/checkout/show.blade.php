@extends('layouts.app')

@section('title', 'Detail Verifikasi Check-out')

@section('breadcrumb')
    Beranda /
    <a href="{{ route('pengelola.checkout.index') }}" class="text-decoration-none text-secondary">Verifikasi Check-out</a> /
    <span class="fw-medium text-dark">{{ $detail->kamar->no_kamar }}</span>
@endsection

@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1">
            <h1 class="h3 fw-semibold mb-0">Check-out Kamar {{ $detail->kamar->no_kamar }}</h1>
            @if ($detail->status_pengajuan_checkout !== null)
                <x-badge-status :status="$detail->status_pengajuan_checkout" />
            @endif
        </div>
        <p class="text-secondary mb-0" style="font-size:.875rem">
            Pengajuan #{{ $detail->id_pemesanan }} &middot; {{ $detail->jenis_sewa->label() }}
        </p>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('pengelola.checkout.index') }}" class="btn btn-outline-nestora">Kembali</a>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-body p-4">
                <div class="label-mono mb-3">Identitas Penghuni</div>

                <dl class="row mb-0" style="font-size:.9375rem">
                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Nama Pemesan</dt>
                    <dd class="col-sm-8 fw-semibold mb-2">{{ $detail->pemesanan->nama_pemesan }}</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Email</dt>
                    <dd class="col-sm-8 mb-2">{{ $detail->pemesanan->email_pemesan }}</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-0">Nomor HP</dt>
                    <dd class="col-sm-8 mb-0">{{ $detail->pemesanan->no_hp_pemesan }}</dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-body p-4">
                <div class="label-mono mb-3">Informasi Kamar &amp; Jadwal</div>

                <dl class="row mb-0" style="font-size:.9375rem">
                    <dt class="col-6 text-secondary fw-normal mb-2">Kamar</dt>
                    <dd class="col-6 mb-2">{{ $detail->kamar->no_kamar }} ({{ $detail->kamar->tipe }})</dd>

                    <dt class="col-6 text-secondary fw-normal mb-2">Check-in</dt>
                    <dd class="col-6 mb-2">{{ $detail->tgl_checkin->format('d/m/Y') }}</dd>

                    <dt class="col-6 text-secondary fw-normal mb-2">Check-out</dt>
                    <dd class="col-6 mb-2">{{ $detail->tgl_checkout->format('d/m/Y') }}</dd>

                    <dt class="col-6 text-secondary fw-normal mb-0">Status Kamar</dt>
                    <dd class="col-6 mb-0"><x-badge-status :status="$detail->kamar->status_kamar" /></dd>
                </dl>
            </div>
        </div>
    </div>
</div>

<div class="card mt-4">
    <div class="card-body p-4">
        <div class="label-mono mb-3">Informasi Pengajuan</div>

        <dl class="row mb-0" style="font-size:.9375rem">
            <dt class="col-sm-4 text-secondary fw-normal mb-2">Status Pengajuan</dt>
            <dd class="col-sm-8 mb-2">
                @if ($detail->status_pengajuan_checkout !== null)
                    <x-badge-status :status="$detail->status_pengajuan_checkout" />
                @else
                    <span class="text-secondary">Belum diajukan</span>
                @endif
            </dd>

            <dt class="col-sm-4 text-secondary fw-normal mb-2">Tanggal Pengajuan</dt>
            <dd class="col-sm-8 mb-2">{{ $detail->tgl_pengajuan_checkout?->format('d/m/Y') ?? '-' }}</dd>

            <dt class="col-sm-4 text-secondary fw-normal mb-2">Tanggal Verifikasi</dt>
            <dd class="col-sm-8 mb-2">{{ $detail->tglVerifikasiCheckoutWib()?->format('d/m/Y H:i') ?? '-' }}</dd>

            <dt class="col-sm-4 text-secondary fw-normal mb-0">Alasan Penolakan</dt>
            <dd class="col-sm-8 mb-0">{{ $detail->alasan_penolakan_checkout ?? '-' }}</dd>
        </dl>
    </div>
</div>

@if ($detail->status_pengajuan_checkout === \App\Enums\StatusPengajuan::Menunggu)
    <div class="card mt-4">
        <div class="card-body p-4">
            <div class="label-mono mb-3">Keputusan</div>

            <form method="POST" action="{{ route('pengelola.checkout.setujui', $detail) }}" class="mb-4"
                  onsubmit="return confirm('Setujui pengajuan check-out ini? Masa sewa akan menjadi Selesai dan status kamar dihitung ulang.');">
                @csrf
                <button type="submit" class="btn btn-nestora">Setujui Check-out</button>
            </form>

            <form method="POST" action="{{ route('pengelola.checkout.tolak', $detail) }}"
                  onsubmit="return confirm('Tolak pengajuan check-out ini? Status masa sewa dan kamar tidak berubah.');">
                @csrf
                <div class="mb-2">
                    <label for="alasan_penolakan" class="form-label" style="font-size:.875rem">
                        Tolak Pengajuan — alasan penolakan wajib diisi
                    </label>
                    <textarea id="alasan_penolakan"
                              name="alasan_penolakan"
                              rows="3"
                              class="form-control @error('alasan_penolakan') is-invalid @enderror"
                              maxlength="500"
                              required>{{ old('alasan_penolakan') }}</textarea>
                    @error('alasan_penolakan')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <button type="submit" class="btn btn-outline-danger">Tolak Pengajuan</button>
            </form>
        </div>
    </div>
@else
    <div class="card mt-4">
        <div class="card-body p-4">
            <div class="label-mono mb-3">Hasil Keputusan</div>
            <p class="mb-0" style="font-size:.9375rem">
                Pengajuan ini sudah diproses dan tidak dapat diverifikasi ulang.
            </p>
        </div>
    </div>
@endif

@if ($notifikasi->isNotEmpty())
    <div class="card card-elevated mt-4">
        <div class="card-body app-card-body">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div class="label-mono">Notifikasi Pengajuan</div>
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
@endsection
