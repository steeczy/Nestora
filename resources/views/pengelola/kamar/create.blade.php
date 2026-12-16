@extends('layouts.app')

@section('title', 'Tambah Kamar')

@section('breadcrumb')
    Beranda /
    <a href="{{ route('pengelola.kamar.index') }}" class="text-decoration-none text-secondary">Data Kamar</a> /
    <span class="fw-medium text-dark">Tambah</span>
@endsection

@section('content')
<div class="app-page-head">
    <div class="app-page-head-copy">
        <h1 class="app-page-title">Tambah Kamar</h1>
        <p class="app-text-body text-secondary mb-0">
            Tambahkan kamar baru beserta kapasitas, fasilitas, dan tarif sewa yang ditawarkan.
        </p>
    </div>
</div>

<div class="card card-elevated">
    <div class="card-body app-card-body">
        @include('pengelola.kamar._form', [
            'kamar' => null,
            'action' => route('pengelola.kamar.store'),
            'method' => 'POST',
        ])
    </div>
</div>
@endsection
