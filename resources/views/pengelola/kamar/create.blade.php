@extends('layouts.app')

@section('title', 'Tambah Kamar')

@section('breadcrumb')
    Beranda /
    <a href="{{ route('pengelola.kamar.index') }}" class="text-decoration-none text-secondary">Data Kamar</a> /
    <span class="fw-medium text-dark">Tambah</span>
@endsection

@section('content')
<div class="mb-4">
    <h1 class="h3 fw-semibold mb-1">Tambah Kamar</h1>
    <p class="text-secondary mb-0" style="font-size:.875rem">
        Tambahkan kamar baru beserta kapasitas, fasilitas, dan tarif sewa yang ditawarkan.
    </p>
</div>

<div class="card">
    <div class="card-body p-4">
        @include('pengelola.kamar._form', [
            'kamar' => null,
            'action' => route('pengelola.kamar.store'),
            'method' => 'POST',
        ])
    </div>
</div>
@endsection
