@extends('layouts.app')

@section('title', "Pengajuan #{$pemesanan->getKey()}")

@section('breadcrumb')
    Beranda /
    <a href="{{ route('pengelola.pemesanan.index') }}" class="text-decoration-none text-secondary">Pemesanan</a> /
    <span class="fw-medium text-dark">#{{ $pemesanan->getKey() }}</span>
@endsection

@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1">
            <h1 class="h3 fw-semibold mb-0">Pengajuan #{{ $pemesanan->getKey() }}</h1>
            <x-badge-status :status="$pemesanan->status_pemesanan" />
        </div>
        <p class="text-secondary mb-0" style="font-size:.875rem">
            Diajukan {{ $pemesanan->tgl_pemesanan->format('d M Y') }}
        </p>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('pengelola.pemesanan.index') }}" class="btn btn-outline-nestora">Kembali</a>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-body p-4">
                <div class="label-mono mb-3">Informasi Pemesan</div>

                <dl class="row mb-0" style="font-size:.9375rem">
                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Nomor Pemesanan</dt>
                    <dd class="col-sm-8 fw-semibold mb-2">#{{ $pemesanan->getKey() }}</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Tanggal Pengajuan</dt>
                    <dd class="col-sm-8 mb-2">{{ $pemesanan->tgl_pemesanan->format('d/m/Y') }}</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Nama Pemesan</dt>
                    <dd class="col-sm-8 mb-2">{{ $pemesanan->nama_pemesan }}</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Email</dt>
                    <dd class="col-sm-8 mb-2">{{ $pemesanan->email_pemesan }}</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-2">Nomor HP</dt>
                    <dd class="col-sm-8 mb-2">{{ $pemesanan->no_hp_pemesan }}</dd>

                    <dt class="col-sm-4 text-secondary fw-normal mb-0">Status Pemesanan</dt>
                    <dd class="col-sm-8 mb-0">
                        <x-badge-status :status="$pemesanan->status_pemesanan" />
                    </dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-body p-4">
                <div class="label-mono mb-3">Ringkasan</div>

                <div class="d-flex align-items-center justify-content-between border-bottom pb-2 mb-3">
                    <span class="text-secondary" style="font-size:.875rem">Jumlah Kamar</span>
                    <span class="fw-semibold">{{ $pemesanan->detail->count() }}</span>
                </div>

                <div class="d-flex align-items-center justify-content-between">
                    <span class="text-secondary" style="font-size:.875rem">Total Harga</span>
                    <span class="h5 fw-semibold mb-0">
                        {{ \App\Models\Kamar::formatRupiah($pemesanan->total_harga) }}
                    </span>
                </div>

                @if ($pemesanan->status_pemesanan === \App\Enums\StatusPemesanan::Ditolak)
                    <div class="alert alert-light border mt-4 mb-0 py-2 px-3" style="font-size:.8125rem">
                        <div class="label-mono mb-1">Alasan Penolakan</div>
                        {{ $pemesanan->alasan_penolakan ?? '-' }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="card mt-4">
    <div class="card-body p-4">
        <div class="label-mono mb-3">Rincian Kamar</div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="label-mono py-3 px-3 border-bottom">Kamar</th>
                        <th class="label-mono py-3 px-3 border-bottom">Jenis Sewa</th>
                        <th class="label-mono py-3 px-3 border-bottom">Check-in</th>
                        <th class="label-mono py-3 px-3 border-bottom">Check-out</th>
                        <th class="label-mono py-3 px-3 border-bottom">Periode</th>
                        <th class="label-mono py-3 px-3 border-bottom">Harga Satuan</th>
                        <th class="label-mono py-3 px-3 border-bottom text-end">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($pemesanan->detail as $rincian)
                        <tr>
                            <td class="px-3 py-3">
                                <div class="fw-semibold">{{ $rincian->kamar->no_kamar }}</div>
                                <div class="text-secondary" style="font-size:.8125rem">{{ $rincian->kamar->tipe }}</div>
                            </td>
                            <td class="px-3 py-3" style="font-size:.875rem">{{ $rincian->jenis_sewa->label() }}</td>
                            <td class="px-3 py-3" style="font-size:.875rem">{{ $rincian->tgl_checkin->format('d/m/Y') }}</td>
                            <td class="px-3 py-3" style="font-size:.875rem">{{ $rincian->tgl_checkout->format('d/m/Y') }}</td>
                            <td class="px-3 py-3" style="font-size:.875rem">
                                {{ $rincian->jumlah_periode }} {{ $rincian->jenis_sewa->satuan() }}
                            </td>
                            <td class="px-3 py-3" style="font-size:.875rem">
                                {{ \App\Models\Kamar::formatRupiah($rincian->harga_satuan) }}
                            </td>
                            <td class="px-3 py-3 text-end fw-semibold" style="font-size:.875rem">
                                {{ \App\Models\Kamar::formatRupiah($rincian->subtotal) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

@if ($pemesanan->status_pemesanan === \App\Enums\StatusPemesanan::Menunggu)
    <div class="card mt-4">
        <div class="card-body p-4">
            <div class="label-mono mb-3">Keputusan</div>

            <div class="d-flex flex-wrap gap-2 mb-4">
                <form method="POST" action="{{ route('pengelola.pemesanan.setujui', $pemesanan) }}">
                    @csrf
                    <button type="submit" class="btn btn-nestora">Setujui Pengajuan</button>
                </form>
            </div>

            <form method="POST" action="{{ route('pengelola.pemesanan.tolak', $pemesanan) }}">
                @csrf
                <div class="mb-2">
                    <label for="alasan_penolakan" class="form-label" style="font-size:.875rem">
                        Tolak Pengajuan — alasan penolakan wajib diisi
                    </label>
                    <textarea id="alasan_penolakan"
                              name="alasan_penolakan"
                              rows="3"
                              class="form-control @error('alasan_penolakan') is-invalid @enderror"
                              maxlength="500"
                              required>{{ old('alasan_penolakan') }}</textarea>
                    @error('alasan_penolakan')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <button type="submit" class="btn btn-outline-danger">Tolak Pengajuan</button>
            </form>
        </div>
    </div>
@else
    <div class="card mt-4">
        <div class="card-body p-4">
            <div class="label-mono mb-3">Hasil Keputusan</div>
            <p class="mb-0" style="font-size:.9375rem">
                Pengajuan ini sudah <strong>{{ $pemesanan->status_pemesanan->label() }}</strong>
                dan tidak dapat diputuskan ulang.
            </p>
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-body p-4">
            <div class="label-mono mb-3">Sampaikan Hasil ke Calon Penghuni</div>

            @if ($pemesanan->id_user !== null)
                <p class="text-secondary" style="font-size:.875rem">
                    Hasil keputusan ini juga dikirim sebagai notifikasi dalam aplikasi ke akun penghuni yang
                    terhubung dengan pengajuan ini. Untuk menyapa langsung lewat WhatsApp, gunakan tautan di
                    bawah untuk membuka pesan, lalu kirim sendiri secara manual.
                </p>
            @else
                <p class="text-secondary" style="font-size:.875rem">
                    Pengajuan ini belum terhubung dengan akun penghuni, sehingga notifikasi dalam aplikasi
                    belum dapat dikirim. Hubungi calon penghuni melalui tautan pesan WhatsApp manual di bawah
                    (bila nomor valid) atau melalui email dan nomor yang tertera.
                </p>
            @endif

            <dl class="row mb-3" style="font-size:.875rem">
                <dt class="col-sm-3 text-secondary fw-normal">Email</dt>
                <dd class="col-sm-9">{{ $pemesanan->email_pemesan }}</dd>

                <dt class="col-sm-3 text-secondary fw-normal mb-0">Nomor HP</dt>
                <dd class="col-sm-9 mb-0">{{ $pemesanan->no_hp_pemesan }}</dd>
            </dl>

            @if ($tautanWhatsapp !== null)
                <a href="{{ $tautanWhatsapp }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="btn btn-outline-nestora">
                    Buka Pesan WhatsApp (kirim manual)
                </a>
            @else
                <div class="alert alert-light border mb-0 py-2 px-3" style="font-size:.8125rem">
                    Nomor HP tidak dapat dinormalisasi menjadi format WhatsApp. Hubungi pemesan
                    melalui email atau nomor di atas.
                </div>
            @endif
        </div>
    </div>
@endif

@if ($pemesanan->status_pemesanan === \App\Enums\StatusPemesanan::Disetujui)
    <div class="card mt-4">
        <div class="card-body p-4">
            <div class="label-mono mb-3">Akun Penghuni</div>

            @if ($pemesanan->id_user === null)
                @if ($peringatanAkun !== null)
                    <div class="alert alert-warning py-2 px-3 mb-3" style="font-size:.8125rem">
                        {{ $peringatanAkun }}
                    </div>
                @endif

                <p class="text-secondary mb-3" style="font-size:.875rem">
                    Akun penghuni dibuat otomatis saat pengajuan disetujui, lalu tautan aktivasi dikirim ke
                    email pemesan ({{ $pemesanan->email_pemesan }}). Jika akun belum terbentuk, tekan tombol
                    di bawah untuk mencoba lagi — akun yang sudah ada tidak dibuat ulang.
                </p>

                <div class="d-flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('pengelola.pemesanan.buat-akun', $pemesanan) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-nestora">Kirim Ulang Email Aktivasi</button>
                    </form>
                </div>
            @else
                <dl class="row mb-3" style="font-size:.875rem">
                    <dt class="col-sm-3 text-secondary fw-normal">Email Akun</dt>
                    <dd class="col-sm-9">{{ $pemesanan->user?->email }}</dd>

                    <dt class="col-sm-3 text-secondary fw-normal mb-0">Status Akun</dt>
                    <dd class="col-sm-9 mb-0">{{ $pemesanan->user?->status?->label() }}</dd>
                </dl>

                @if ($emailAktivasi !== null)
                    @if ($emailAktivasi['terkirim'])
                        <div class="alert alert-success py-2 px-3 mb-3" style="font-size:.8125rem">
                            Email aktivasi telah diserahkan ke server email untuk
                            <strong>{{ $emailAktivasi['email'] }}</strong>.
                            Tautan berlaku 72 jam dan hanya dapat digunakan satu kali.
                            Bila belum tampak di Inbox, periksa folder Spam atau Promosi.
                        </div>
                    @else
                        <div class="alert alert-danger py-2 px-3 mb-3" style="font-size:.8125rem">
                            Server email menolak pengiriman ke <strong>{{ $emailAktivasi['email'] }}</strong>.
                            Akun sudah tersimpan dengan status Menunggu Aktivasi. Periksa konfigurasi SMTP,
                            lalu kirim ulang tautan aktivasi di bawah.
                        </div>
                    @endif
                @endif

                @if ($pemesanan->user?->status === \App\Enums\StatusUser::MenungguAktivasi)
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <form method="POST" action="{{ route('pengelola.pemesanan.buat-akun', $pemesanan) }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-nestora">Kirim Ulang Email Aktivasi</button>
                        </form>
                        <span class="text-secondary" style="font-size:.8125rem">
                            Mengirim ulang akan menerbitkan tautan baru dan menonaktifkan tautan sebelumnya.
                        </span>
                    </div>
                @else
                    <div class="alert alert-light border mb-0 py-2 px-3" style="font-size:.8125rem">
                        Akun sudah aktif. Tautan aktivasi tidak diperlukan lagi.
                    </div>
                @endif
            @endif
        </div>
    </div>
@endif
@endsection
