@extends('layouts.app')

@section('title', 'Tambah Penghuni')

@section('breadcrumb')
    Beranda /
    <a href="{{ route('pengelola.penghuni.index') }}" class="text-decoration-none text-secondary">Data Penghuni</a> /
    <span class="fw-medium text-dark">Tambah</span>
@endsection

@section('content')
<div class="app-page-head">
    <div class="app-page-head-copy">
        <h1 class="app-page-title">Tambah Penghuni</h1>
        <p class="app-text-body text-secondary mb-0">
            Tambahkan akun penghuni baru; sistem akan mengirim email aktivasi ke alamat email yang diisi.
        </p>
    </div>
</div>

<div class="card card-elevated">
    <div class="card-body app-card-body">
        @include('pengelola.penghuni._form', [
            'penghuni' => null,
            'action' => route('pengelola.penghuni.store'),
            'method' => 'POST',
        ])
    </div>
</div>
@endsection
