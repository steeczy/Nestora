@extends('layouts.app')

@section('title', 'Pengaturan')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Pengaturan</span>
@endsection

@section('content')
<div class="app-page-head">
    <div class="app-page-head-copy">
        <h1 class="app-page-title">Pengaturan</h1>
        <p class="app-text-body text-secondary mb-0">
            Atur persetujuan penerimaan pengingat tagihan melalui WhatsApp.
        </p>
    </div>
</div>

@if (session('status'))
    <div class="alert alert-success" role="alert">{{ session('status') }}</div>
@endif

<div class="card card-elevated">
    <div class="card-body">
        <h2 class="h5 fw-semibold mb-2">Pengingat Tagihan WhatsApp</h2>
        <p class="app-text-meta text-secondary mb-3">
            Jika disetujui, Nestora akan mengirim pengingat tagihan (H-3, H-1, dan saat terlambat)
            ke nomor WhatsApp akun Anda yang berisi tautan halaman tagihan.
        </p>

        <p class="mb-3">
            Status saat ini:
            @if ($user->persetujuan_whatsapp)
                <span class="badge rounded-pill badge-soft-sage">Aktif</span>
            @else
                <span class="badge rounded-pill badge-soft-beige">Tidak Aktif</span>
            @endif
        </p>

        <div class="alert {{ $user->persetujuan_whatsapp ? 'alert-success' : 'alert-light border' }} py-2 mb-3" role="status">
            @if ($user->persetujuan_whatsapp)
                Pengingat WhatsApp aktif. Nestora akan mengirim pengingat tagihan secara otomatis sesuai jadwal selama tagihan belum lunas.
            @else
                Pengingat WhatsApp belum aktif. Kamu belum menerima pengingat otomatis melalui WhatsApp.
            @endif
        </div>

        <p class="app-text-meta text-secondary mb-3">
            Pengingat dikirim otomatis oleh sistem 3 hari sebelum jatuh tempo, 1 hari sebelum jatuh tempo,
            dan ketika tagihan terlambat selama belum lunas. Kamu tidak perlu meminta pengingat setiap kali
            jatuh tempo, dan dapat mencabut persetujuan kapan saja.
        </p>

        <form method="POST" action="{{ route('penghuni.pengaturan.whatsapp') }}">
            @csrf
            @if ($user->persetujuan_whatsapp)
                <input type="hidden" name="aksi" value="cabut">
                <button type="submit" class="btn btn-outline-danger">Cabut Persetujuan</button>
            @else
                <input type="hidden" name="aksi" value="setuju">
                <button type="submit" class="btn btn-primary">Aktifkan Pengingat WhatsApp</button>
            @endif
        </form>
    </div>
</div>
@endsection
