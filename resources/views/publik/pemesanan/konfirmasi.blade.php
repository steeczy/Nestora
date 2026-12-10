@extends('layouts.base')

@section('title', "Pengajuan #{$pemesanan->getKey()}")

@section('body_class', 'nestora-public')

@section('body')
@include('publik.partials.navbar')

<main class="public-section" style="padding-top:7.5rem">
    <div class="container">
        <div class="text-center mb-4 mb-lg-5">
            <span class="public-section-label d-block">Pengajuan Terkirim</span>
            <h1 class="public-section-title mt-2 mb-2">Terima kasih, {{ $pemesanan->nama_pemesan }}.</h1>
            <p class="public-body-text mb-0">
                Pengajuan pemesanan Anda sedang menunggu persetujuan Pengelola Kost.
            </p>
        </div>

        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="card shadow-sm">
                    <div class="card-body p-4">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 pb-3 border-bottom">
                            <div>
                                <div class="label-mono mb-1">Nomor Pemesanan</div>
                                <div class="h4 fw-semibold mb-0">#{{ $pemesanan->getKey() }}</div>
                            </div>
                            <x-badge-status :status="$pemesanan->status_pemesanan" />
                        </div>

                        <dl class="row mb-0" style="font-size:.875rem">
                            <dt class="col-sm-5 text-secondary fw-normal mb-2">Tanggal pengajuan</dt>
                            <dd class="col-sm-7 mb-2">{{ $pemesanan->tgl_pemesanan->format('d M Y') }}</dd>

                            <dt class="col-sm-5 text-secondary fw-normal mb-2">Nama pemesan</dt>
                            <dd class="col-sm-7 mb-2">{{ $pemesanan->nama_pemesan }}</dd>

                            <dt class="col-sm-5 text-secondary fw-normal mb-2">Email</dt>
                            <dd class="col-sm-7 mb-2">{{ $pemesanan->email_pemesan }}</dd>

                            <dt class="col-sm-5 text-secondary fw-normal mb-2">Nomor HP</dt>
                            <dd class="col-sm-7 mb-2">{{ $pemesanan->no_hp_pemesan }}</dd>
                        </dl>

                        <div class="label-mono mt-4 mb-2">Rincian Kamar</div>

                        @foreach ($pemesanan->detail as $detail)
                            <div class="border rounded-3 p-3 mb-2">
                                <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                                    <span class="fw-semibold">Kamar {{ $detail->kamar->no_kamar }}</span>
                                    <span class="text-secondary" style="font-size:.8125rem">
                                        {{ $detail->kamar->tipe }}
                                    </span>
                                </div>

                                <dl class="row mb-0" style="font-size:.875rem">
                                    <dt class="col-sm-5 text-secondary fw-normal mb-1">Jenis sewa</dt>
                                    <dd class="col-sm-7 mb-1">{{ $detail->jenis_sewa->label() }}</dd>

                                    <dt class="col-sm-5 text-secondary fw-normal mb-1">Check-in</dt>
                                    <dd class="col-sm-7 mb-1">{{ $detail->tgl_checkin->format('d M Y') }}</dd>

                                    <dt class="col-sm-5 text-secondary fw-normal mb-1">Check-out</dt>
                                    <dd class="col-sm-7 mb-1">{{ $detail->tgl_checkout->format('d M Y') }}</dd>

                                    <dt class="col-sm-5 text-secondary fw-normal mb-1">Jumlah periode</dt>
                                    <dd class="col-sm-7 mb-1">{{ $detail->jumlah_periode }} {{ $detail->jenis_sewa->satuan() }}</dd>

                                    <dt class="col-sm-5 text-secondary fw-normal mb-1">Harga satuan</dt>
                                    <dd class="col-sm-7 mb-1">{{ \App\Models\Kamar::formatRupiah($detail->harga_satuan) }}</dd>

                                    <dt class="col-sm-5 text-secondary fw-normal mb-0">Subtotal</dt>
                                    <dd class="col-sm-7 fw-semibold mb-0">{{ \App\Models\Kamar::formatRupiah($detail->subtotal) }}</dd>
                                </dl>
                            </div>
                        @endforeach

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border-top mt-3 pt-3">
                            <span class="label-mono">Total Harga</span>
                            <span class="h5 fw-semibold mb-0">{{ \App\Models\Kamar::formatRupiah($pemesanan->total_harga) }}</span>
                        </div>

                        <p class="text-secondary mt-4 mb-0" style="font-size:.8125rem">
                            Simpan nomor pengajuan ini. Pengelola Kost akan menghubungi Anda melalui email
                            atau nomor HP yang didaftarkan.
                        </p>
                    </div>
                </div>

                <div class="text-center mt-4">
                    <a href="{{ route('beranda') }}" class="btn btn-nestora px-4">Kembali ke Beranda</a>
                </div>
            </div>
        </div>
    </div>
</main>

@include('publik.partials.footer')
@endsection
