@extends('layouts.base')

@section('body')
<div class="nestora-app d-flex min-vh-100">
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
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.penghuni.*') ? 'active' : '' }}"
                           href="{{ route('pengelola.penghuni.index') }}">Data Penghuni</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.pemesanan.*') ? 'active' : '' }}"
                           href="{{ route('pengelola.pemesanan.index') }}">Pemesanan</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.checkin.*') ? 'active' : '' }}"
                           href="{{ route('pengelola.checkin.index') }}">Check-in</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.checkout.*') ? 'active' : '' }}"
                           href="{{ route('pengelola.checkout.index') }}">Check-out</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.tagihan.*') ? 'active' : '' }}"
                           href="{{ route('pengelola.tagihan.index') }}">Tagihan</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.riwayat-pembayaran.*') ? 'active' : '' }}"
                           href="{{ route('pengelola.riwayat-pembayaran.index') }}">Riwayat Pembayaran</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.laporan-keuangan.*') ? 'active' : '' }}"
                           href="{{ route('pengelola.laporan-keuangan.index') }}">Laporan Keuangan</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 d-flex align-items-center justify-content-between {{ request()->routeIs('pengelola.notifikasi.*') ? 'active' : '' }}"
                           href="{{ route('pengelola.notifikasi.index') }}">
                            <span>Notifikasi</span>
                            @if (($jumlahNotifikasiBelumDibaca ?? 0) > 0)
                                <span class="badge rounded-pill {{ request()->routeIs('pengelola.notifikasi.*') ? 'text-bg-light text-dark' : 'badge-soft-sage' }}"
                                      aria-label="{{ $jumlahNotifikasiBelumDibaca }} notifikasi belum dibaca">
                                    {{ $jumlahNotifikasiBelumDibaca > 9 ? '9+' : $jumlahNotifikasiBelumDibaca }}
                                </span>
                            @endif
                        </a>
                    </li>
                @endif

                @if (auth()->user()->isPenghuni())
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 {{ request()->routeIs('penghuni.dashboard') ? 'active' : '' }}"
                           href="{{ route('penghuni.dashboard') }}">Portal Penghuni</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 {{ request()->routeIs('penghuni.checkin.*') ? 'active' : '' }}"
                           href="{{ route('penghuni.checkin.index') }}">Pengajuan Check-in</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 {{ request()->routeIs('penghuni.checkout.*') ? 'active' : '' }}"
                           href="{{ route('penghuni.checkout.index') }}">Pengajuan Check-out</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 {{ request()->routeIs('penghuni.tagihan.*') ? 'active' : '' }}"
                           href="{{ route('penghuni.tagihan.index') }}">Tagihan</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 {{ request()->routeIs('penghuni.riwayat-pembayaran.*') ? 'active' : '' }}"
                           href="{{ route('penghuni.riwayat-pembayaran.index') }}">Riwayat Pembayaran</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 d-flex align-items-center justify-content-between {{ request()->routeIs('penghuni.notifikasi.*') ? 'active' : '' }}"
                           href="{{ route('penghuni.notifikasi.index') }}">
                            <span>Notifikasi</span>
                            @if (($jumlahNotifikasiBelumDibaca ?? 0) > 0)
                                <span class="badge rounded-pill {{ request()->routeIs('penghuni.notifikasi.*') ? 'text-bg-light text-dark' : 'badge-soft-sage' }}"
                                      aria-label="{{ $jumlahNotifikasiBelumDibaca }} notifikasi belum dibaca">
                                    {{ $jumlahNotifikasiBelumDibaca > 9 ? '9+' : $jumlahNotifikasiBelumDibaca }}
                                </span>
                            @endif
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link px-3 py-2 {{ request()->routeIs('penghuni.pengaturan.*') ? 'active' : '' }}"
                           href="{{ route('penghuni.pengaturan.index') }}">Pengaturan</a>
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
        {{-- Navigasi mobile: sidebar disembunyikan di layar kecil. --}}
        <nav class="app-nav-mobile d-lg-none border-bottom">
            <div class="d-flex align-items-center justify-content-between px-3 py-2">
                <span class="fw-semibold" style="font-size:.875rem">Nestora</span>
                <button class="btn btn-sm btn-outline-nestora" type="button"
                        data-bs-toggle="collapse" data-bs-target="#navMobile"
                        aria-expanded="false" aria-controls="navMobile">Menu</button>
            </div>

            <div id="navMobile" class="collapse">
                <ul class="nav flex-column gap-1 px-2 pb-3">
                    @if (auth()->user()->isPengelola())
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.dashboard') ? 'active' : '' }}"
                               href="{{ route('pengelola.dashboard') }}">Dashboard</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.kamar.*') ? 'active' : '' }}"
                               href="{{ route('pengelola.kamar.index') }}">Data Kamar</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.penghuni.*') ? 'active' : '' }}"
                               href="{{ route('pengelola.penghuni.index') }}">Data Penghuni</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.pemesanan.*') ? 'active' : '' }}"
                               href="{{ route('pengelola.pemesanan.index') }}">Pemesanan</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.checkin.*') ? 'active' : '' }}"
                               href="{{ route('pengelola.checkin.index') }}">Check-in</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.checkout.*') ? 'active' : '' }}"
                               href="{{ route('pengelola.checkout.index') }}">Check-out</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.tagihan.*') ? 'active' : '' }}"
                               href="{{ route('pengelola.tagihan.index') }}">Tagihan</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.riwayat-pembayaran.*') ? 'active' : '' }}"
                               href="{{ route('pengelola.riwayat-pembayaran.index') }}">Riwayat Pembayaran</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 {{ request()->routeIs('pengelola.laporan-keuangan.*') ? 'active' : '' }}"
                               href="{{ route('pengelola.laporan-keuangan.index') }}">Laporan Keuangan</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 d-flex align-items-center justify-content-between {{ request()->routeIs('pengelola.notifikasi.*') ? 'active' : '' }}"
                               href="{{ route('pengelola.notifikasi.index') }}">
                                <span>Notifikasi</span>
                                @if (($jumlahNotifikasiBelumDibaca ?? 0) > 0)
                                    <span class="badge rounded-pill {{ request()->routeIs('pengelola.notifikasi.*') ? 'text-bg-light text-dark' : 'badge-soft-sage' }}"
                                          aria-label="{{ $jumlahNotifikasiBelumDibaca }} notifikasi belum dibaca">
                                        {{ $jumlahNotifikasiBelumDibaca > 9 ? '9+' : $jumlahNotifikasiBelumDibaca }}
                                    </span>
                                @endif
                            </a>
                        </li>
                    @elseif (auth()->user()->isPenghuni())
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 {{ request()->routeIs('penghuni.dashboard') ? 'active' : '' }}"
                               href="{{ route('penghuni.dashboard') }}">Portal Penghuni</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 {{ request()->routeIs('penghuni.checkin.*') ? 'active' : '' }}"
                               href="{{ route('penghuni.checkin.index') }}">Pengajuan Check-in</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 {{ request()->routeIs('penghuni.checkout.*') ? 'active' : '' }}"
                               href="{{ route('penghuni.checkout.index') }}">Pengajuan Check-out</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 {{ request()->routeIs('penghuni.tagihan.*') ? 'active' : '' }}"
                               href="{{ route('penghuni.tagihan.index') }}">Tagihan</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 {{ request()->routeIs('penghuni.riwayat-pembayaran.*') ? 'active' : '' }}"
                               href="{{ route('penghuni.riwayat-pembayaran.index') }}">Riwayat Pembayaran</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 d-flex align-items-center justify-content-between {{ request()->routeIs('penghuni.notifikasi.*') ? 'active' : '' }}"
                               href="{{ route('penghuni.notifikasi.index') }}">
                                <span>Notifikasi</span>
                                @if (($jumlahNotifikasiBelumDibaca ?? 0) > 0)
                                    <span class="badge rounded-pill {{ request()->routeIs('penghuni.notifikasi.*') ? 'text-bg-light text-dark' : 'badge-soft-sage' }}"
                                          aria-label="{{ $jumlahNotifikasiBelumDibaca }} notifikasi belum dibaca">
                                        {{ $jumlahNotifikasiBelumDibaca > 9 ? '9+' : $jumlahNotifikasiBelumDibaca }}
                                    </span>
                                @endif
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 {{ request()->routeIs('penghuni.pengaturan.*') ? 'active' : '' }}"
                               href="{{ route('penghuni.pengaturan.index') }}">Pengaturan</a>
                        </li>
                    @endif
                </ul>

                <form method="POST" action="{{ route('logout') }}" class="border-top p-3">
                    @csrf
                    <button type="submit" class="btn btn-outline-nestora btn-sm w-100">Keluar</button>
                </form>
            </div>
        </nav>

        <header class="app-header sticky-top">
            <div class="app-header-inner d-flex align-items-center justify-content-between px-3 px-sm-4 py-3">
                <div class="app-breadcrumb text-secondary">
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

        <main class="container-fluid app-main px-3 px-sm-4 py-4">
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
