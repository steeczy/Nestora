@extends('layouts.app')

@section('title', "Edit Penghuni {$penghuni->name}")

@section('breadcrumb')
    Beranda /
    <a href="{{ route('pengelola.penghuni.index') }}" class="text-decoration-none text-secondary">Data Penghuni</a> /
    <a href="{{ route('pengelola.penghuni.show', $penghuni) }}" class="text-decoration-none text-secondary">{{ $penghuni->name }}</a> /
    <span class="fw-medium text-dark">Edit</span>
@endsection

@section('content')
<div class="app-page-head">
    <div class="app-page-head-copy">
        <h1 class="app-page-title">Edit Penghuni</h1>
        <p class="app-text-body text-secondary mb-0">
            Perbarui nama, email, atau nomor HP penghuni.
        </p>
    </div>
</div>

<div class="card card-elevated">
    <div class="card-body app-card-body">
        @include('pengelola.penghuni._form', [
            'penghuni' => $penghuni,
            'action' => route('pengelola.penghuni.update', $penghuni),
            'method' => 'PUT',
        ])
    </div>
</div>
@endsection
