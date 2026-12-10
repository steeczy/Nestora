@extends('layouts.app')

@section('title', 'Portal Penghuni')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Portal Penghuni</span>
@endsection

@section('content')
<div class="mb-4">
    <h1 class="h3 fw-semibold mb-1">Selamat datang, {{ $penghuni->name }}.</h1>
    <p class="text-secondary mb-0" style="font-size:.875rem">
        Portal Penghuni Nestora. Kelola pengajuan check-in masa sewa Anda dari sini.
    </p>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-body p-4">
                <div class="label-mono mb-3">Informasi Akun</div>

                <dl class="row mb-0" style="font-size:.9375rem">
                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Nama</dt>
                    <dd class="col-sm-8 fw-semibold mb-2">{{ $penghuni->name }}</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Email</dt>
                    <dd class="col-sm-8 mb-2">{{ $penghuni->email }}</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Nomor HP</dt>
                    <dd class="col-sm-8 mb-2">{{ $penghuni->no_hp ?? '-' }}</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-0">Status Akun</dt>
                    <dd class="col-sm-8 mb-0">{{ $penghuni->status->label() }}</dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-body p-4">
                <div class="label-mono mb-3">Pengajuan Check-in</div>
                <p class="text-secondary" style="font-size:.875rem">
                    @if ($statusAktif)
                        Lihat masa sewa Anda dan ajukan check-in pada jadwal yang berlaku.
                    @else
                        Akun Anda belum aktif sehingga pengajuan check-in belum dapat dibuat.
                    @endif
                </p>
                <a href="{{ route('penghuni.checkin.index') }}" class="btn btn-nestora">Buka Pengajuan Check-in</a>

                <hr class="my-4">

                <div class="label-mono mb-3">Pengajuan Check-out</div>
                <p class="text-secondary" style="font-size:.875rem">
                    @if ($statusAktif)
                        Ajukan check-out untuk masa sewa yang masih aktif.
                    @else
                        Akun Anda belum aktif sehingga pengajuan check-out belum dapat dibuat.
                    @endif
                </p>
                <a href="{{ route('penghuni.checkout.index') }}" class="btn btn-outline-nestora">Buka Pengajuan Check-out</a>
            </div>
        </div>
    </div>
</div>

<div class="card mt-4">
    <div class="card-body p-4">
        <div class="label-mono mb-3">Notifikasi Terbaru</div>

        @if ($notifikasi->isEmpty())
            <p class="text-secondary mb-0" style="font-size:.875rem">
                Belum ada notifikasi hasil check-in.
            </p>
        @else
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
        @endif
    </div>
</div>
@endsection
