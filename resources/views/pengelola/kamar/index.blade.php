@extends('layouts.app')

@section('title', 'Data Kamar')

@section('breadcrumb')
    Beranda / <span class="fw-medium text-dark">Data Kamar</span>
@endsection

@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 fw-semibold mb-1">Data Kamar</h1>
        <p class="text-secondary mb-0" style="font-size:.875rem">
            Kelola kamar, tarif, dan ketersediaan.
        </p>
    </div>
    <a href="{{ route('pengelola.kamar.create') }}" class="btn btn-nestora">
        Tambah Kamar
    </a>
</div>

<div class="row g-3 mb-4">
    @foreach (\App\Enums\StatusKamar::cases() as $statusItem)
        <div class="col-12 col-sm-4">
            <div class="card h-100">
                <div class="card-body p-3 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="label-mono mb-1">{{ $statusItem->label() }}</div>
                        <div class="h4 fw-semibold mb-0">{{ $ringkasan[$statusItem->value] ?? 0 }}</div>
                    </div>
                    <x-badge-status :status="$statusItem" />
                </div>
            </div>
        </div>
    @endforeach
</div>

@if ($kamarList->isEmpty())
    <div class="card">
        <div class="card-body text-center py-5 px-4">
            <div class="brand-mark mx-auto mb-3" style="background:var(--nestora-sage-soft);color:var(--nestora-sage-deep)">
                K
            </div>
            <h2 class="h5 fw-semibold mb-1">Belum ada kamar.</h2>
            <p class="text-secondary mb-3" style="font-size:.875rem">
                Tambahkan data kamar pertama beserta tarif sewa yang ditawarkan.
            </p>
            <a href="{{ route('pengelola.kamar.create') }}" class="btn btn-nestora">
                Tambah Kamar
            </a>
        </div>
    </div>
@else
    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="label-mono py-3 px-4 border-bottom">Kamar</th>
                        <th class="label-mono py-3 px-3 border-bottom">Kapasitas</th>
                        <th class="label-mono py-3 px-3 border-bottom">Tarif Tersedia</th>
                        <th class="label-mono py-3 px-3 border-bottom">Status</th>
                        <th class="label-mono py-3 px-4 border-bottom text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($kamarList as $kamar)
                        <tr>
                            <td class="px-4 py-3">
                                <div class="fw-semibold">{{ $kamar->no_kamar }}</div>
                                <div class="text-secondary" style="font-size:.8125rem">{{ $kamar->tipe }}</div>
                            </td>
                            <td class="px-3 py-3" style="font-size:.875rem">
                                {{ $kamar->kapasitas }} orang
                            </td>
                            <td class="px-3 py-3" style="font-size:.875rem">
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
                                    @if ($kamar->bolehDihapus())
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
                                                title="Kamar berstatus {{ $kamar->status_kamar->label() }} tidak dapat dihapus">
                                            Hapus
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="modal fade" id="hapusKamarModal" tabindex="-1" aria-labelledby="hapusKamarModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius:.75rem">
                <div class="modal-header border-bottom">
                    <h2 class="modal-title h5 fw-semibold" id="hapusKamarModalLabel">Hapus kamar?</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <dl class="row mb-3" style="font-size:.875rem">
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
                    <p class="text-danger mb-0" style="font-size:.875rem">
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
