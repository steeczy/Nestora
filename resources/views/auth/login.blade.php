@extends('layouts.base')

@section('title', 'Masuk')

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
                    <h1 class="h5 fw-semibold mb-1">Masuk ke Nestora</h1>
                    <p class="text-secondary mb-4" style="font-size:.875rem">
                        Gunakan akun yang telah terdaftar.
                    </p>

                    @if ($errors->any())
                        <div class="alert alert-danger py-2" role="alert" style="font-size:.875rem">
                            {{ $errors->first() }}
                        </div>
                    @endif

                    <form method="POST" action="{{ route('login') }}" novalidate>
                        @csrf

                        <div class="mb-3">
                            <label for="email" class="label-mono d-block mb-1">Alamat email</label>
                            <input id="email" name="email" type="email" value="{{ old('email') }}"
                                   class="form-control @error('email') is-invalid @enderror"
                                   autocomplete="email" autofocus required>
                        </div>

                        <div class="mb-3">
                            <label for="password" class="label-mono d-block mb-1">Kata sandi</label>
                            <input id="password" name="password" type="password"
                                   class="form-control @error('password') is-invalid @enderror"
                                   autocomplete="current-password" required>
                        </div>

                        <div class="form-check mb-4">
                            <input class="form-check-input" type="checkbox" value="1" id="remember" name="remember">
                            <label class="form-check-label" for="remember" style="font-size:.875rem">Ingat saya</label>
                        </div>

                        <button type="submit" class="btn btn-nestora w-100">Masuk</button>
                    </form>
                </div>
            </div>

            <p class="text-center text-secondary mt-3 mb-0" style="font-size:.8125rem">
                <a href="{{ route('beranda') }}" class="text-decoration-none">Kembali ke beranda</a>
            </p>
        </div>
    </main>
</div>
@endsection
