@extends('layouts.base')

@section('title', 'Aktivasi Akun')

@section('body')
<div class="min-vh-100 d-flex flex-column">
    <header class="border-bottom bg-white">
        <div class="container d-flex align-items-center justify-content-between py-3">
            <a href="{{ route('beranda') }}" class="d-flex align-items-center gap-2 text-decoration-none text-dark">
                <span class="brand-mark">N</span>
                <span class="fw-semibold">Nestora</span>
            </a>
        </div>
    </header>

    <main class="flex-grow-1 d-flex align-items-center justify-content-center px-3">
        <div class="w-100 py-5" style="max-width:26rem">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    @if ($token === null)
                        <h1 class="h5 fw-semibold mb-1">Tautan aktivasi tidak berlaku</h1>
                        <p class="text-secondary mb-0" style="font-size:.875rem">
                            Tautan ini tidak valid, sudah digunakan, atau sudah kedaluwarsa.
                            Silakan hubungi Pengelola Kost untuk meminta tautan aktivasi baru.
                        </p>
                    @else
                        <h1 class="h5 fw-semibold mb-1">Aktivasi akun</h1>
                        <p class="text-secondary mb-4" style="font-size:.875rem">
                            @if (filled($nama))
                                Halo {{ $nama }}, tetapkan kata sandi untuk mengaktifkan akun Nestora Anda.
                            @else
                                Tetapkan kata sandi untuk mengaktifkan akun Nestora Anda.
                            @endif
                        </p>

                        @if (session('error'))
                            <div class="alert alert-danger py-2" role="alert" style="font-size:.875rem">
                                {{ session('error') }}
                            </div>
                        @endif

                        <form method="POST" action="{{ route('aktivasi.simpan', ['token' => $token]) }}" novalidate>
                            @csrf

                            <div class="mb-3">
                                <label for="password" class="label-mono d-block mb-1">Kata sandi baru</label>
                                <input id="password" name="password" type="password"
                                       class="form-control @error('password') is-invalid @enderror"
                                       autocomplete="new-password" required>
                                @error('password')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="mb-4">
                                <label for="password_confirmation" class="label-mono d-block mb-1">Ulangi kata sandi</label>
                                <input id="password_confirmation" name="password_confirmation" type="password"
                                       class="form-control" autocomplete="new-password" required>
                            </div>

                            <button type="submit" class="btn btn-nestora w-100">Aktifkan Akun</button>
                        </form>
                    @endif
                </div>
            </div>

            <p class="text-center text-secondary mt-3 mb-0" style="font-size:.8125rem">
                <a href="{{ route('beranda') }}" class="text-decoration-none">Kembali ke beranda</a>
            </p>
        </div>
    </main>
</div>
@endsection
