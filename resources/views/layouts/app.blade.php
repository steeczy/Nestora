@extends('layouts.base')

@section('body')
<div class="d-flex min-vh-100">
    <aside class="sidebar d-none d-lg-flex flex-column">
        <div class="d-flex align-items-center gap-2 px-4 py-4">
            <span class="brand-mark">N</span>
            <div>
                <div class="fw-semibold lh-1">Nestora</div>
                <div class="text-secondary" style="font-size:.6875rem">
                    {{ auth()->user()->isPengelola() ? 'Kost Management' : 'Resident Portal' }}
                </div>
            </div>
        </div>

        <nav class="flex-grow-1 px-2 pb-2">
            <div class="label-mono px-3 pb-2">{{ auth()->user()->role->label() }}</div>
            <ul class="nav flex-column gap-1">
                @if (auth()->user()->isPengelola())
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.dashboard') ? 'active' : '' }}"
                           href="{{ route('pengelola.dashboard') }}">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.kamar.*') ? 'active' : '' }}"
                           href="{{ route('pengelola.kamar.index') }}">Data Kamar</a>
                    </li>
                @endif
            </ul>
        </nav>

        <form method="POST" action="{{ route('logout') }}" class="border-top p-3">
            @csrf
            <button type="submit" class="btn btn-outline-nestora btn-sm w-100">Keluar</button>
        </form>
    </aside>

    <div class="flex-grow-1 min-w-0">
        <header class="border-bottom bg-white sticky-top">
            <div class="d-flex align-items-center justify-content-between px-3 px-sm-4 py-3">
                <div class="text-secondary" style="font-size:.875rem">
                    @yield('breadcrumb', 'Beranda')
                </div>
                <div class="d-flex align-items-center gap-2 border-start ps-3">
                    <span class="rounded-circle badge-soft-sage d-inline-flex align-items-center justify-content-center"
                          style="width:2.25rem;height:2.25rem;font-size:.75rem;font-weight:600">
                        {{ strtoupper(mb_substr(auth()->user()->name, 0, 2)) }}
                    </span>
                    <div class="d-none d-sm-block lh-1">
                        <div class="fw-medium" style="font-size:.875rem">{{ auth()->user()->name }}</div>
                        <div class="text-secondary" style="font-size:.6875rem">{{ auth()->user()->role->label() }}</div>
                    </div>
                </div>
            </div>
        </header>

        <main class="container-fluid px-3 px-sm-4 py-4" style="max-width:72rem">
            @if (session('status'))
                <div class="alert alert-success" role="alert">{{ session('status') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
            @endif
            @yield('content')
        </main>
    </div>
</div>
@endsection
