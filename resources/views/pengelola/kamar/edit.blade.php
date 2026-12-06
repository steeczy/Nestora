@extends('layouts.app')

@section('title', "Edit Kamar {$kamar->no_kamar}")

@section('breadcrumb')
    Beranda /
    <a href="{{ route('pengelola.kamar.index') }}" class="text-decoration-none text-secondary">Data Kamar</a> /
    <a href="{{ route('pengelola.kamar.show', $kamar) }}" class="text-decoration-none text-secondary">{{ $kamar->no_kamar }}</a> /
    <span class="fw-medium text-dark">Edit</span>
@endsection

@section('content')
<div class="mb-4">
    <h1 class="h3 fw-semibold mb-1">Edit Kamar {{ $kamar->no_kamar }}</h1>
    <p class="text-secondary mb-0" style="font-size:.875rem">
        Perbarui informasi kamar atau tarif sewa yang tersedia.
    </p>
</div>

<div class="card">
    <div class="card-body p-4">
        @include('pengelola.kamar._form', [
            'kamar' => $kamar,
            'action' => route('pengelola.kamar.update', $kamar),
            'method' => 'PUT',
        ])
    </div>
</div>
@endsection
