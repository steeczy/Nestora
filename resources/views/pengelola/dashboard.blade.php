@extends('layouts.app')

@section('title', 'Dashboard')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Dashboard</span>
@endsection

@section('content')
<div class="mb-4">
    <h1 class="h3 fw-semibold mb-1">Dashboard</h1>
    <p class="text-secondary mb-0" style="font-size:.875rem">
        Selamat datang, {{ auth()->user()->name }}.
    </p>
</div>

<div class="card">
    <div class="card-body p-4">
        <div class="label-mono mb-2">Status implementasi</div>
        <p class="mb-0" style="font-size:.875rem">
            Fondasi autentikasi dan pembatasan hak akses sudah aktif.
            Ringkasan tagihan, notifikasi, dan grafik pendapatan akan ditambahkan
            pada tahap pengembangan berikutnya.
        </p>
    </div>
</div>
@endsection
