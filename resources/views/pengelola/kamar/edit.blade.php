@extends('layouts.app')

@section('title', "Edit Kamar {$kamar->no_kamar}")

@section('breadcrumb')
    Beranda /
    <a href="{{ route('pengelola.kamar.index') }}" class="text-decoration-none text-secondary">Data Kamar</a> /
    <a href="{{ route('pengelola.kamar.show', $kamar) }}" class="text-decoration-none text-secondary">{{ $kamar->no_kamar }}</a> /
    <span class="fw-medium text-dark">Edit</span>
@endsection

@section('content')
<div class="app-page-head">
    <div class="app-page-head-copy">
        <h1 class="app-page-title">Edit Kamar {{ $kamar->no_kamar }}</h1>
        <p class="app-text-body text-secondary mb-0">
            Perbarui informasi kamar atau tarif sewa yang tersedia.
        </p>
    </div>
</div>

<div class="card card-elevated">
    <div class="card-body app-card-body">
        @include('pengelola.kamar._form', [
            'kamar' => $kamar,
            'action' => route('pengelola.kamar.update', $kamar),
            'method' => 'PUT',
        ])
    </div>
</div>
@endsection
