@extends('layouts.app')

@section('title', "Detail Penghuni {$penghuni->name}")

@section('breadcrumb')
    Beranda /
    <a href="{{ route('pengelola.penghuni.index') }}" class="text-decoration-none text-secondary">Data Penghuni</a> /
    <span class="fw-medium text-dark">{{ $penghuni->name }}</span>
@endsection

@section('content')
@php
    $alasanHapus = $penghuni->alasanTidakDapatDihapus();
    $totalTagihan = $penghuni->pemesanan->sum(fn ($p) => $p->detail->sum(fn ($d) => $d->tagihan->count()));
@endphp

<div class="app-page-head">
    <div class="app-page-head-copy">
        <div class="app-page-title-row">
            <h1 class="app-page-title">{{ $penghuni->name }}</h1>
            <x-badge-status :status="$penghuni->status" />
        </div>
        <p class="app-text-body text-secondary mb-0">
            {{ $penghuni->email }}
        </p>
    </div>

    <div class="app-action-buttons">
        <a href="{{ route('pengelola.penghuni.index') }}" class="btn btn-outline-nestora">Kembali</a>
        <a href="{{ route('pengelola.penghuni.edit', $penghuni) }}" class="btn btn-nestora">Edit</a>
        @if ($alasanHapus === null)
            <button type="button"
                    class="btn btn-outline-danger"
                    data-bs-toggle="modal"
                    data-bs-target="#hapusPenghuniDetailModal">
                Hapus
            </button>
        @else
            <button type="button"
                    class="btn btn-outline-danger"
                    disabled
                    title="{{ $alasanHapus }}">
                Hapus
            </button>
        @endif
    </div>
</div>

<div class="row g-3 g-lg-4 mb-4">
    <div class="col-12 col-lg-7">
        <div class="card card-elevated h-100">
            <div class="card-body app-card-body">
                <div class="label-mono mb-3">Informasi Penghuni</div>

                <dl class="row app-dl app-detail-text mb-0">
                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Nama Lengkap</dt>
                    <dd class="col-12 col-sm-8 fw-semibold mb-3 mb-sm-2">{{ $penghuni->name }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Email</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2">{{ $penghuni->email }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Nomor HP</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2">{{ $penghuni->no_hp ?? '-' }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Role</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2">{{ $penghuni->role->label() }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Status Akun</dt>
                    <dd class="col-12 col-sm-8 mb-0">
                        <x-badge-status :status="$penghuni->status" />
                    </dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card card-elevated h-100">
            <div class="card-body app-card-body">
                <div class="label-mono mb-3">Status Aktivasi</div>

                @if ($emailAktivasi !== null)
                    @if ($emailAktivasi['terkirim'])
                        <div class="alert alert-success py-2 px-3 mb-3" style="font-size:.8125rem">
                            Email aktivasi berhasil dikirim ke <strong>{{ $emailAktivasi['email'] }}</strong>.
                            Tautan berlaku 72 jam dan hanya dapat digunakan satu kali.
                        </div>
                    @else
                        <div class="alert alert-danger py-2 px-3 mb-3" style="font-size:.8125rem">
                            Email aktivasi gagal dikirim ke <strong>{{ $emailAktivasi['email'] }}</strong>.
                            Akun sudah tersimpan dengan status Menunggu Aktivasi. Silakan coba kirim ulang di bawah.
                        </div>
                    @endif
                @endif

                @if ($penghuni->status === \App\Enums\StatusUser::MenungguAktivasi)
                    <p class="app-text-meta text-secondary mb-3">
                        Akun masih menunggu aktivasi. Penghuni belum dapat masuk sebelum menetapkan kata sandi
                        melalui tautan aktivasi yang dikirim ke email <strong>{{ $penghuni->email }}</strong>.
                    </p>

                    <form method="POST" action="{{ route('pengelola.penghuni.kirim-ulang-aktivasi', $penghuni) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-nestora app-mobile-btn w-100">
                            Kirim Ulang Email Aktivasi
                        </button>
                    </form>
                    <div class="app-text-caption text-secondary mt-2">
                        Mengirim ulang akan menerbitkan tautan baru dan menonaktifkan tautan sebelumnya.
                    </div>
                @else
                    <div class="alert alert-light border mb-0 py-2 px-3 app-text-meta">
                        Akun sudah aktif. Tautan aktivasi tidak diperlukan lagi.
                    </div>
                @endif

                @if ($alasanHapus !== null)
                    <div class="alert alert-light border mt-3 mb-0 py-2 px-3 app-text-meta">
                        {{ $alasanHapus }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="card card-elevated">
    <div class="card-body app-card-body">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
                <div class="label-mono mb-1">Riwayat Pemesanan</div>
                <p class="app-text-meta text-secondary mb-0">
                    Data pemesanan yang terhubung dengan akun ini. Snapshot identitas pemesanan lama tidak berubah saat profil diedit.
                </p>
            </div>
            @if ($totalTagihan > 0)
                <a href="{{ route('pengelola.riwayat-pembayaran.index', ['penghuni_id' => $penghuni->getKey()]) }}"
                   class="btn btn-sm btn-outline-nestora">
                    Lihat Riwayat Pembayaran
                </a>
            @endif
        </div>

        @if ($penghuni->pemesanan->isEmpty())
            <div class="app-empty-state py-4">
                <div class="app-empty-icon mx-auto mb-3">P</div>
                <h2 class="h6 fw-semibold mb-1">Belum ada pemesanan.</h2>
                <p class="app-text-meta text-secondary mb-0">
                    Akun ini belum terhubung dengan data pemesanan mana pun.
                </p>
            </div>
        @else
            <div class="d-flex flex-column gap-3">
                @foreach ($penghuni->pemesanan as $pemesanan)
                    <article class="border rounded-3 p-3">
                        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-2">
                            <div>
                                <a href="{{ route('pengelola.pemesanan.show', $pemesanan) }}"
                                   class="fw-semibold text-decoration-none text-reset">
                                    Pemesanan #{{ $pemesanan->getKey() }}
                                </a>
                                <div class="app-text-caption">
                                    Tanggal pengajuan {{ $pemesanan->tgl_pemesanan->format('d/m/Y') }}
                                    &middot; Total {{ \App\Models\Kamar::formatRupiah($pemesanan->total_harga) }}
                                </div>
                            </div>
                            <x-badge-status :status="$pemesanan->status_pemesanan" />
                        </div>

                        @if ($pemesanan->alasan_penolakan !== null)
                            <div class="app-text-meta text-secondary mb-2">
                                Alasan penolakan: {{ $pemesanan->alasan_penolakan }}
                            </div>
                        @endif

                        @if ($pemesanan->detail->isEmpty())
                            <div class="app-text-meta text-secondary">Tidak ada rincian kamar.</div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th scope="col" class="label-mono">Kamar</th>
                                            <th scope="col" class="label-mono">Jenis Sewa</th>
                                            <th scope="col" class="label-mono">Periode Sewa</th>
                                            <th scope="col" class="label-mono">Status Sewa</th>
                                            <th scope="col" class="label-mono">Tagihan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($pemesanan->detail as $detail)
                                            <tr>
                                                <td class="app-text-meta">
                                                    <div class="fw-semibold">{{ $detail->kamar->no_kamar }}</div>
                                                    <div class="app-text-caption">{{ $detail->kamar->tipe }}</div>
                                                </td>
                                                <td class="app-text-meta">{{ $detail->jenis_sewa->label() }}</td>
                                                <td class="app-text-meta">
                                                    {{ $detail->tgl_checkin->format('d/m/Y') }} –
                                                    {{ $detail->tgl_checkout->format('d/m/Y') }}
                                                </td>
                                                <td>
                                                    @if ($detail->status_sewa !== null)
                                                        <x-badge-status :status="$detail->status_sewa" />
                                                    @else
                                                        <span class="app-text-caption">-</span>
                                                    @endif
                                                </td>
                                                <td class="app-text-meta">
                                                    @if ($detail->tagihan->isEmpty())
                                                        <span class="text-secondary">Belum ada tagihan</span>
                                                    @else
                                                        <div class="d-flex flex-column gap-1">
                                                            @foreach ($detail->tagihan as $tagihan)
                                                                <span>
                                                                    {{ $tagihan->periode_tagihan->format('m/Y') }} –
                                                                    {{ \App\Models\Kamar::formatRupiah($tagihan->nominal_tagihan) }}
                                                                    <span class="text-secondary">
                                                                        ({{ $tagihan->statusTampilan()->label() }})
                                                                    </span>
                                                                </span>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</div>

@if ($alasanHapus === null)
    <div class="modal fade" id="hapusPenghuniDetailModal" tabindex="-1" aria-labelledby="hapusPenghuniDetailLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius:.75rem">
                <div class="modal-header border-bottom">
                    <h2 class="modal-title h5 fw-semibold" id="hapusPenghuniDetailLabel">Hapus penghuni?</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2 app-detail-text">
                        Anda akan menghapus akun penghuni <strong>{{ $penghuni->name }}</strong>
                        ({{ $penghuni->email }}).
                    </p>
                    <p class="text-danger mb-0 app-text-meta">
                        Tindakan ini permanen dan tidak dapat dibatalkan.
                    </p>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-outline-nestora" data-bs-dismiss="modal">Batal</button>
                    <form method="POST" action="{{ route('pengelola.penghuni.destroy', $penghuni) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger">Hapus</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection
