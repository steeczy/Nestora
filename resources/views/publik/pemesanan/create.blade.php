@extends('layouts.base')

@section('title', 'Pemesanan Kamar')

@section('body_class', 'nestora-public')

@section('body')
@include('publik.partials.navbar')

@php
    $tarifJson = json_encode($tarifPerKamar, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT);

    // Baris awal: old input bila validasi gagal, jika tidak kamar dari URL.
    $barisAwal = old('details');

    if (! is_array($barisAwal) || $barisAwal === []) {
        $barisAwal = [[
            'id_kamar' => $kamar->getKey(),
            'jenis_sewa' => '',
            'tgl_checkin' => old('tgl_checkin'),
            'tgl_checkout' => old('tgl_checkout'),
        ]];
    }

    $errorBaris = [];
    foreach ($errors->keys() as $kunci) {
        if (preg_match('/^details\.(\d+)\./', $kunci, $m) === 1) {
            $errorBaris[(int) $m[1]] = true;
        }
    }
@endphp

<main class="public-section" style="padding-top:7.5rem">
    <div class="container">
        <div class="mb-4 mb-lg-5">
            <a href="{{ route('beranda') }}#kamar" class="public-link text-decoration-none d-inline-flex align-items-center gap-1 mb-3">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                Kembali ke daftar kamar
            </a>
            <span class="public-section-label d-block">Formulir Pemesanan</span>
            <h1 class="public-section-title mt-2 mb-0">Ajukan pemesanan kamar.</h1>
        </div>

        <div class="row g-4">
            <div class="col-lg-5 order-lg-2">
                <div class="public-room-card rounded-4 overflow-hidden shadow-sm bg-white">
                    <div class="public-room-img position-relative">
                        <img src="{{ asset('images/room-placeholder.jpg') }}"
                             alt="Ilustrasi kamar {{ $kamar->no_kamar }} (placeholder)"
                             class="w-100 h-100 object-fit-cover" loading="lazy">
                        <span class="public-room-badge position-absolute top-0 start-0 m-3">{{ $kamar->status_kamar->label() }}</span>
                    </div>
                    <div class="p-4">
                        <h2 class="h5 fw-semibold mb-1">Kamar {{ $kamar->no_kamar }}</h2>
                        <p class="public-body-small text-secondary mb-3">
                            {{ $kamar->tipe }} &middot; {{ $kamar->kapasitas }} orang
                        </p>

                        @if (filled($kamar->fasilitas))
                            <p class="public-body-small text-secondary mb-3" style="font-size:.8125rem">
                                {{ $kamar->fasilitas }}
                            </p>
                        @endif

                        <div class="d-flex flex-wrap gap-2">
                            @foreach ($kamar->tarifTersedia() as $label => $harga)
                                <span class="public-price-chip">{{ $label }} {{ $harga }}</span>
                            @endforeach
                        </div>

                        <p class="text-secondary mt-3 mb-0" style="font-size:.8125rem">
                            Ketersediaan kamar akan diperiksa berdasarkan tanggal sewa yang dipilih.
                            Total biaya dihitung otomatis oleh sistem.
                        </p>
                    </div>
                </div>
            </div>

            <div class="col-lg-7 order-lg-1">
                <div class="card shadow-sm">
                    <div class="card-body p-4">
                        <h2 class="h6 fw-semibold mb-1">Data Pemesan</h2>
                        <p class="text-secondary mb-4" style="font-size:.875rem">
                            Tidak perlu membuat akun untuk mengajukan pemesanan.
                        </p>

                        @if ($errors->any())
                            <div class="alert alert-danger py-2" role="alert" style="font-size:.875rem">
                                <ul class="mb-0 ps-3">
                                    @foreach ($errors->all() as $pesan)
                                        <li>{{ $pesan }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <form method="POST" action="{{ route('pemesanan.store') }}" novalidate>
                            @csrf

                            <div class="row g-3">
                                <div class="col-12">
                                    <label for="nama_pemesan" class="label-mono d-block mb-1">Nama pemesan <span class="text-danger">*</span></label>
                                    <input id="nama_pemesan" name="nama_pemesan" type="text" maxlength="100"
                                           value="{{ old('nama_pemesan') }}"
                                           class="form-control @error('nama_pemesan') is-invalid @enderror"
                                           autocomplete="name" required>
                                    @error('nama_pemesan')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-md-6">
                                    <label for="email_pemesan" class="label-mono d-block mb-1">Email <span class="text-danger">*</span></label>
                                    <input id="email_pemesan" name="email_pemesan" type="email" maxlength="150"
                                           value="{{ old('email_pemesan') }}"
                                           class="form-control @error('email_pemesan') is-invalid @enderror"
                                           autocomplete="email" required>
                                    @error('email_pemesan')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-md-6">
                                    <label for="no_hp_pemesan" class="label-mono d-block mb-1">Nomor HP <span class="text-danger">*</span></label>
                                    <input id="no_hp_pemesan" name="no_hp_pemesan" type="tel" maxlength="20"
                                           value="{{ old('no_hp_pemesan') }}"
                                           placeholder="Contoh: 081234567890"
                                           class="form-control @error('no_hp_pemesan') is-invalid @enderror"
                                           autocomplete="tel" required>
                                    @error('no_hp_pemesan')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            <hr class="my-4">

                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                                <div>
                                    <h2 class="h6 fw-semibold mb-1">Rincian Kamar</h2>
                                    <p class="text-secondary mb-0" style="font-size:.8125rem">
                                        Satu pengajuan dapat memuat beberapa kamar dengan periode berbeda.
                                    </p>
                                </div>
                            </div>

                            <div id="barisKamar" data-tarif="{{ $tarifJson }}">
                                @foreach ($barisAwal as $i => $baris)
                                    @include('publik.pemesanan._baris', [
                                        'i' => $i,
                                        'baris' => $baris,
                                        'kamarPilihan' => $kamarPilihan,
                                        'adaError' => isset($errorBaris[$i]),
                                    ])
                                @endforeach
                            </div>

                            <button type="button" id="tambahBaris" class="btn btn-outline-nestora btn-sm mt-3">
                                + Tambah Kamar
                            </button>

                            <div class="d-flex flex-wrap gap-2 mt-4 pt-3 border-top">
                                <button type="submit" class="btn btn-nestora px-4">Kirim Pengajuan</button>
                                <a href="{{ route('beranda') }}#kamar" class="btn btn-outline-nestora px-4">Batal</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<template id="templateBaris">
    @include('publik.pemesanan._baris', [
        'i' => '__INDEX__',
        'baris' => ['id_kamar' => '', 'jenis_sewa' => '', 'tgl_checkin' => '', 'tgl_checkout' => ''],
        'kamarPilihan' => $kamarPilihan,
        'adaError' => false,
    ])
</template>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const wadah = document.getElementById('barisKamar');
        const tombolTambah = document.getElementById('tambahBaris');
        const template = document.getElementById('templateBaris');

        if (! wadah || ! tombolTambah || ! template) {
            return;
        }

        const tarif = JSON.parse(wadah.dataset.tarif || '{}');
        const MAKS_BARIS = 10;

        // Indeks baru diambil dari data-indeks terbesar + 1 agar tidak bentrok
        // setelah baris tengah dihapus. Lubang indeks dibiarkan apa adanya.
        let nextIndex = 0;
        wadah.querySelectorAll('.baris-kamar').forEach(function (baris) {
            const indeks = parseInt(baris.dataset.indeks, 10);
            if (! isNaN(indeks) && indeks >= nextIndex) {
                nextIndex = indeks + 1;
            }
        });

        const segarkanTombolTambah = function () {
            tombolTambah.disabled = wadah.querySelectorAll('.baris-kamar').length >= MAKS_BARIS;
        };

        // Isi pilihan jenis sewa sesuai tarif kamar pada baris tersebut.
        const segarkanJenisSewa = function (baris) {
            const kamarSelect = baris.querySelector('.pilih-kamar');
            const jenisSelect = baris.querySelector('.pilih-jenis-sewa');
            const info = baris.querySelector('.info-tarif');

            if (! kamarSelect || ! jenisSelect) {
                return;
            }

            const terpilih = jenisSelect.dataset.terpilih || jenisSelect.value || '';
            const daftar = tarif[kamarSelect.value] || {};

            jenisSelect.innerHTML = '';

            const kosong = document.createElement('option');
            kosong.value = '';
            kosong.textContent = 'Pilih jenis sewa';
            jenisSelect.appendChild(kosong);

            let ditemukan = false;

            Object.keys(daftar).forEach(function (nilai) {
                const opsi = document.createElement('option');
                opsi.value = nilai;
                opsi.textContent = daftar[nilai].label + ' — ' + daftar[nilai].harga;
                jenisSelect.appendChild(opsi);

                if (nilai === terpilih) {
                    ditemukan = true;
                }
            });

            jenisSelect.value = ditemukan ? terpilih : '';
            delete jenisSelect.dataset.terpilih;

            if (Object.keys(daftar).length === 0) {
                jenisSelect.innerHTML = '<option value="">Tarif belum tersedia</option>';
            }

            if (info) {
                const label = jenisSelect.value && daftar[jenisSelect.value]
                    ? 'Tarif: ' + daftar[jenisSelect.value].harga
                    : '';
                info.textContent = label;
            }
        };

        // Sinkronkan nilai jenis sewa setelah render pertama (termasuk old input).
        wadah.querySelectorAll('.baris-kamar').forEach(segarkanJenisSewa);
        segarkanTombolTambah();

        wadah.addEventListener('change', function (event) {
            if (event.target.classList.contains('pilih-kamar')) {
                const baris = event.target.closest('.baris-kamar');
                const jenisSelect = baris?.querySelector('.pilih-jenis-sewa');

                // Kamar berganti: jenis sewa lama belum tentu berlaku.
                if (jenisSelect) {
                    delete jenisSelect.dataset.terpilih;
                }

                if (baris) {
                    segarkanJenisSewa(baris);
                }
            }

            if (event.target.classList.contains('pilih-jenis-sewa')) {
                const baris = event.target.closest('.baris-kamar');
                const info = baris?.querySelector('.info-tarif');
                const daftar = tarif[baris?.querySelector('.pilih-kamar')?.value] || {};

                if (info) {
                    info.textContent = daftar[event.target.value]
                        ? 'Tarif: ' + daftar[event.target.value].harga
                        : '';
                }
            }
        });

        // Hapus baris tambahan; minimal satu baris harus tersisa.
        wadah.addEventListener('click', function (event) {
            const tombol = event.target.closest('.hapus-baris');

            if (! tombol) {
                return;
            }

            if (wadah.querySelectorAll('.baris-kamar').length <= 1) {
                return;
            }

            tombol.closest('.baris-kamar')?.remove();
            segarkanTombolTambah();
        });

        // Tambah baris baru dari template.
        tombolTambah.addEventListener('click', function () {
            if (wadah.querySelectorAll('.baris-kamar').length >= MAKS_BARIS) {
                return;
            }

            const html = template.innerHTML.replaceAll('__INDEX__', String(nextIndex));
            const sementara = document.createElement('div');
            sementara.innerHTML = html.trim();

            const barisBaru = sementara.firstElementChild;

            if (! barisBaru) {
                return;
            }

            nextIndex += 1;
            wadah.appendChild(barisBaru);
            segarkanJenisSewa(barisBaru);
            segarkanTombolTambah();
        });
    });
</script>

@include('publik.partials.footer')
@endsection
