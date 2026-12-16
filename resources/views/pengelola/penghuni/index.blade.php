@extends('layouts.app')

@section('title', 'Data Penghuni')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Data Penghuni</span>
@endsection

@section('content')
<div class="app-page-head">
    <div class="app-page-head-copy">
        <h1 class="app-page-title">Data Penghuni</h1>
        <p class="app-text-body text-secondary mb-0">
            Kelola akun penghuni, data kontak, dan status aktivasi.
        </p>
    </div>
    <a href="{{ route('pengelola.penghuni.create') }}" class="btn btn-nestora app-mobile-btn">
        Tambah Penghuni
    </a>
</div>

<div class="row g-3 mb-3 mb-sm-4">
    @foreach (\App\Enums\StatusUser::cases() as $statusItem)
        <div class="col-12 col-sm-6">
            <div class="card card-elevated h-100">
                <div class="card-body p-3 d-flex align-items-center justify-content-between gap-2">
                    <div>
                        <div class="label-mono mb-1">{{ $statusItem->label() }}</div>
                        <div class="app-stat-value mb-0">{{ $ringkasan[$statusItem->value] ?? 0 }}</div>
                    </div>
                    <x-badge-status :status="$statusItem" />
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="card card-elevated mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('pengelola.penghuni.index') }}" class="row g-3 align-items-end">
            <div class="col-12 col-md-5">
                <label for="q" class="label-section d-block mb-2">Cari Penghuni</label>
                <input type="search" id="q" name="q" value="{{ $q }}"
                       class="form-control"
                       placeholder="Nama, email, atau nomor HP">
            </div>
            <div class="col-12 col-md-3">
                <label for="status" class="label-section d-block mb-2">Status Akun</label>
                <select name="status" id="status" class="form-select">
                    <option value="">Semua Status</option>
                    @foreach (\App\Enums\StatusUser::cases() as $statusItem)
                        <option value="{{ $statusItem->value }}" @selected($status === $statusItem)>
                            {{ $statusItem->label() }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-auto">
                <div class="riwayat-filter-actions">
                    <button type="submit" class="btn btn-nestora">Terapkan</button>
                    @if ($q !== '' || $status !== null)
                        <a href="{{ route('pengelola.penghuni.index') }}" class="btn btn-outline-nestora">Reset</a>
                    @endif
                </div>
            </div>
        </form>
    </div>
</div>

@if ($daftar->isEmpty())
    <div class="card card-elevated">
        <div class="card-body app-empty-state">
            <div class="app-empty-icon mx-auto mb-3">P</div>
            <h2 class="h5 fw-semibold mb-1">
                @if ($q !== '' || $status !== null)
                    Tidak ada penghuni yang sesuai.
                @else
                    Belum ada data penghuni.
                @endif
            </h2>
            <p class="app-text-meta text-secondary mb-3">
                @if ($q !== '' || $status !== null)
                    Coba ubah kata kunci pencarian atau filter status akun.
                @else
                    Tambahkan akun penghuni baru; sistem akan mengirim email aktivasi ke alamat yang didaftarkan.
                @endif
            </p>
            @if ($q === '' && $status === null)
                <a href="{{ route('pengelola.penghuni.create') }}" class="btn btn-nestora">
                    Tambah Penghuni
                </a>
            @endif
        </div>
    </div>
@else
    {{-- Desktop: tabel penuh mulai ≥1200px --}}
    <div class="card card-elevated d-none d-xl-block">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th scope="col" class="label-mono py-3 px-4 border-bottom">Penghuni</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Email</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Nomor HP</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Status Akun</th>
                        <th scope="col" class="label-mono py-3 px-4 border-bottom text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($daftar as $penghuni)
                        @php($alasanHapus = $penghuni->alasanTidakDapatDihapus())
                        <tr>
                            <td class="px-4 py-3">
                                <div class="fw-semibold">{{ $penghuni->name }}</div>
                                <div class="app-text-caption">
                                    {{ $penghuni->pemesanan_exists ? 'Memiliki riwayat pemesanan' : 'Belum memiliki pemesanan' }}
                                </div>
                            </td>
                            <td class="px-3 py-3 app-text-meta">{{ $penghuni->email }}</td>
                            <td class="px-3 py-3 app-text-meta">{{ $penghuni->no_hp ?? '-' }}</td>
                            <td class="px-3 py-3">
                                <x-badge-status :status="$penghuni->status" />
                            </td>
                            <td class="px-4 py-3 text-end">
                                <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                    <a href="{{ route('pengelola.penghuni.show', $penghuni) }}"
                                       class="btn btn-sm btn-outline-nestora">Detail</a>
                                    <a href="{{ route('pengelola.penghuni.edit', $penghuni) }}"
                                       class="btn btn-sm btn-outline-nestora">Edit</a>
                                    @if ($alasanHapus === null)
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger"
                                                data-bs-toggle="modal"
                                                data-bs-target="#hapusPenghuniModal"
                                                data-action="{{ route('pengelola.penghuni.destroy', $penghuni) }}"
                                                data-nama="{{ $penghuni->name }}"
                                                data-email="{{ $penghuni->email }}"
                                                data-hp="{{ $penghuni->no_hp ?? '-' }}"
                                                data-status-label="{{ $penghuni->status->label() }}"
                                                data-status-class="{{ $penghuni->status->badgeClass() }}">
                                            Hapus
                                        </button>
                                    @else
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger"
                                                disabled
                                                title="{{ $alasanHapus }}">
                                            Hapus
                                        </button>
                                    @endif
                                </div>
                                @if ($alasanHapus !== null)
                                    <div class="app-text-caption text-secondary mt-1">{{ $alasanHapus }}</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Mobile/tablet: kartu penghuni vertikal --}}
    <div class="app-mobile-list d-xl-none">
        @foreach ($daftar as $penghuni)
            @php($alasanHapus = $penghuni->alasanTidakDapatDihapus())
            <article class="app-mobile-card">
                <div class="app-mobile-card-head">
                    <div>
                        <h2 class="app-mobile-card-title">{{ $penghuni->name }}</h2>
                        <div class="app-mobile-card-sub">{{ $penghuni->email }}</div>
                        <div class="app-mobile-card-sub">{{ $penghuni->no_hp ?? 'Nomor HP belum diisi' }}</div>
                    </div>
                    <x-badge-status :status="$penghuni->status" />
                </div>

                <div class="app-mobile-card-actions">
                    <a href="{{ route('pengelola.penghuni.show', $penghuni) }}"
                       class="btn btn-outline-nestora">Detail</a>
                    <a href="{{ route('pengelola.penghuni.edit', $penghuni) }}"
                       class="btn btn-outline-nestora">Edit</a>
                    @if ($alasanHapus === null)
                        <button type="button"
                                class="btn btn-outline-danger"
                                data-bs-toggle="modal"
                                data-bs-target="#hapusPenghuniModal"
                                data-action="{{ route('pengelola.penghuni.destroy', $penghuni) }}"
                                data-nama="{{ $penghuni->name }}"
                                data-email="{{ $penghuni->email }}"
                                data-hp="{{ $penghuni->no_hp ?? '-' }}"
                                data-status-label="{{ $penghuni->status->label() }}"
                                data-status-class="{{ $penghuni->status->badgeClass() }}">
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
                @if ($alasanHapus !== null)
                    <div class="app-text-caption text-secondary">{{ $alasanHapus }}</div>
                @endif
            </article>
        @endforeach
    </div>

    <div class="mt-3">
        {{ $daftar->links() }}
    </div>

    @if ($daftar->contains(fn ($penghuni) => $penghuni->bolehDihapus()))
    <div class="modal fade" id="hapusPenghuniModal" tabindex="-1" aria-labelledby="hapusPenghuniModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius:.75rem">
                <div class="modal-header border-bottom">
                    <h2 class="modal-title h5 fw-semibold" id="hapusPenghuniModalLabel">Hapus penghuni?</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <dl class="row app-dl app-text-meta mb-3">
                        <dt class="col-4 text-secondary fw-normal">Nama</dt>
                        <dd class="col-8 fw-semibold" id="hapusModalNama"></dd>

                        <dt class="col-4 text-secondary fw-normal">Email</dt>
                        <dd class="col-8" id="hapusModalEmail"></dd>

                        <dt class="col-4 text-secondary fw-normal">Nomor HP</dt>
                        <dd class="col-8" id="hapusModalHp"></dd>

                        <dt class="col-4 text-secondary fw-normal mb-0">Status Akun</dt>
                        <dd class="col-8 mb-0">
                            <span id="hapusModalStatus" class="badge rounded-pill fw-medium"></span>
                        </dd>
                    </dl>
                    <p class="text-danger mb-0 app-text-meta">
                        Penghuni yang akan dihapus: <strong id="hapusModalNamaTegas"></strong>.
                        Tindakan ini permanen dan tidak dapat dibatalkan.
                    </p>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-outline-nestora" data-bs-dismiss="modal">Batal</button>
                    <form id="hapusPenghuniForm" method="POST" action="">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger">Hapus</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const modalEl = document.getElementById('hapusPenghuniModal');
            if (!modalEl) return;

            modalEl.addEventListener('show.bs.modal', function (event) {
                const trigger = event.relatedTarget;
                if (!trigger) return;

                document.getElementById('hapusPenghuniForm').action = trigger.dataset.action || '';
                document.getElementById('hapusModalNama').textContent = trigger.dataset.nama || '';
                document.getElementById('hapusModalNamaTegas').textContent = trigger.dataset.nama || '';
                document.getElementById('hapusModalEmail').textContent = trigger.dataset.email || '';
                document.getElementById('hapusModalHp').textContent = trigger.dataset.hp || '';

                const statusBadge = document.getElementById('hapusModalStatus');
                statusBadge.textContent = trigger.dataset.statusLabel || '';
                statusBadge.className = 'badge rounded-pill fw-medium ' + (trigger.dataset.statusClass || '');
            });
        });
    </script>
    @endif
@endif
@endsection
