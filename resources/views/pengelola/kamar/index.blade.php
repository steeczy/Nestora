@extends('layouts.app')

@section('title', 'Data Kamar')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Data Kamar</span>
@endsection

@section('content')
<div class="app-page-head">
    <div class="app-page-head-copy">
        <h1 class="app-page-title">Data Kamar</h1>
        <p class="app-text-body text-secondary mb-0">
            Kelola kamar, tarif, dan ketersediaan.
        </p>
    </div>
    <a href="{{ route('pengelola.kamar.create') }}" class="btn btn-nestora app-mobile-btn">
        Tambah Kamar
    </a>
</div>

<div class="row g-3 mb-3 mb-sm-4">
    @foreach (\App\Enums\StatusKamar::cases() as $statusItem)
        <div class="col-12 col-sm-4">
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

@if ($kamarList->isEmpty())
    <div class="card card-elevated">
        <div class="card-body app-empty-state">
            <div class="app-empty-icon mx-auto mb-3">K</div>
            <h2 class="h5 fw-semibold mb-1">Belum ada kamar.</h2>
            <p class="app-text-meta text-secondary mb-3">
                Tambahkan data kamar pertama beserta tarif sewa yang ditawarkan.
            </p>
            <a href="{{ route('pengelola.kamar.create') }}" class="btn btn-nestora">
                Tambah Kamar
            </a>
        </div>
    </div>
@else
    {{-- Desktop: tabel penuh mulai ≥1200px --}}
    <div class="card card-elevated d-none d-xl-block">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th scope="col" class="label-mono py-3 px-4 border-bottom">Kamar</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Kapasitas</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Tarif Tersedia</th>
                        <th scope="col" class="label-mono py-3 px-3 border-bottom">Status</th>
                        <th scope="col" class="label-mono py-3 px-4 border-bottom text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($kamarList as $kamar)
                        <tr>
                            <td class="px-4 py-3">
                                <div class="fw-semibold">{{ $kamar->no_kamar }}</div>
                                <div class="app-text-caption">{{ $kamar->tipe }}</div>
                            </td>
                            <td class="px-3 py-3 app-text-meta">
                                {{ $kamar->kapasitas }} orang
                            </td>
                            <td class="px-3 py-3 app-text-meta">
                                @foreach ($kamar->tarifTersedia() as $label => $harga)
                                    <span class="d-inline-block">{{ $label }} {{ $harga }}</span>@if (! $loop->last)<span class="text-secondary mx-1">&middot;</span>@endif
                                @endforeach
                            </td>
                            <td class="px-3 py-3">
                                <x-badge-status :status="$kamar->status_kamar" />
                            </td>
                            <td class="px-4 py-3 text-end">
                                <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                    <a href="{{ route('pengelola.kamar.show', $kamar) }}"
                                       class="btn btn-sm btn-outline-nestora">
                                        Detail
                                    </a>
                                    <a href="{{ route('pengelola.kamar.edit', $kamar) }}"
                                       class="btn btn-sm btn-outline-nestora">
                                        Edit
                                    </a>
                                    @php($alasanHapus = $kamar->alasanTidakDapatDihapus())
                                    @if ($alasanHapus === null)
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger"
                                                data-bs-toggle="modal"
                                                data-bs-target="#hapusKamarModal"
                                                data-action="{{ route('pengelola.kamar.destroy', $kamar) }}"
                                                data-no="{{ $kamar->no_kamar }}"
                                                data-tipe="{{ $kamar->tipe }}"
                                                data-kapasitas="{{ $kamar->kapasitas }} orang"
                                                data-status-label="{{ $kamar->status_kamar->label() }}"
                                                data-status-class="{{ $kamar->status_kamar->badgeClass() }}">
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

    {{-- Mobile/tablet: kartu kamar vertikal --}}
    <div class="app-mobile-list d-xl-none">
        @foreach ($kamarList as $kamar)
            <article class="app-mobile-card">
                <div class="app-mobile-card-head">
                    <div>
                        <h2 class="app-mobile-card-title">Kamar {{ $kamar->no_kamar }}</h2>
                        <div class="app-mobile-card-sub">{{ $kamar->tipe }} &middot; Kapasitas {{ $kamar->kapasitas }} orang</div>
                    </div>
                    <x-badge-status :status="$kamar->status_kamar" />
                </div>

                <div class="app-tarif-list">
                    @foreach ($kamar->tarifTersedia() as $label => $harga)
                        <div class="app-tarif-item">
                            <span class="text-secondary">{{ $label }}</span>
                            <span>{{ $harga }}</span>
                        </div>
                    @endforeach
                </div>

                <div class="app-mobile-card-actions">
                    <a href="{{ route('pengelola.kamar.show', $kamar) }}"
                       class="btn btn-outline-nestora">
                        Detail
                    </a>
                    <a href="{{ route('pengelola.kamar.edit', $kamar) }}"
                       class="btn btn-outline-nestora">
                        Edit
                    </a>
                    @php($alasanHapus = $kamar->alasanTidakDapatDihapus())
                    @if ($alasanHapus === null)
                        <button type="button"
                                class="btn btn-outline-danger"
                                data-bs-toggle="modal"
                                data-bs-target="#hapusKamarModal"
                                data-action="{{ route('pengelola.kamar.destroy', $kamar) }}"
                                data-no="{{ $kamar->no_kamar }}"
                                data-tipe="{{ $kamar->tipe }}"
                                data-kapasitas="{{ $kamar->kapasitas }} orang"
                                data-status-label="{{ $kamar->status_kamar->label() }}"
                                data-status-class="{{ $kamar->status_kamar->badgeClass() }}">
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
                    <div class="app-text-caption text-secondary mt-2">{{ $alasanHapus }}</div>
                @endif
            </article>
        @endforeach
    </div>

    <div class="modal fade" id="hapusKamarModal" tabindex="-1" aria-labelledby="hapusKamarModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius:.75rem">
                <div class="modal-header border-bottom">
                    <h2 class="modal-title h5 fw-semibold" id="hapusKamarModalLabel">Hapus kamar?</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <dl class="row app-dl app-text-meta mb-3">
                        <dt class="col-4 text-secondary fw-normal">Nomor Kamar</dt>
                        <dd class="col-8 fw-semibold" id="hapusModalNo"></dd>

                        <dt class="col-4 text-secondary fw-normal">Tipe</dt>
                        <dd class="col-8" id="hapusModalTipe"></dd>

                        <dt class="col-4 text-secondary fw-normal">Kapasitas</dt>
                        <dd class="col-8" id="hapusModalKapasitas"></dd>

                        <dt class="col-4 text-secondary fw-normal mb-0">Status</dt>
                        <dd class="col-8 mb-0">
                            <span id="hapusModalStatus" class="badge rounded-pill fw-medium"></span>
                        </dd>
                    </dl>
                    <p class="text-danger mb-0 app-text-meta">
                        Tindakan ini tidak dapat dibatalkan.
                    </p>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-outline-nestora" data-bs-dismiss="modal">Batal</button>
                    <form id="hapusKamarForm" method="POST" action="">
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
            const modalEl = document.getElementById('hapusKamarModal');
            if (!modalEl) return;

            modalEl.addEventListener('show.bs.modal', function (event) {
                const trigger = event.relatedTarget;
                if (!trigger) return;

                document.getElementById('hapusKamarForm').action = trigger.dataset.action || '';
                document.getElementById('hapusModalNo').textContent = trigger.dataset.no || '';
                document.getElementById('hapusModalTipe').textContent = trigger.dataset.tipe || '';
                document.getElementById('hapusModalKapasitas').textContent = trigger.dataset.kapasitas || '';

                const statusBadge = document.getElementById('hapusModalStatus');
                statusBadge.textContent = trigger.dataset.statusLabel || '';
                statusBadge.className = 'badge rounded-pill fw-medium ' + (trigger.dataset.statusClass || '');
            });
        });
    </script>
@endif
@endsection
