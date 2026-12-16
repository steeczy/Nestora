@extends('layouts.app')

@section('title', "Detail Kamar {$kamar->no_kamar}")

@section('breadcrumb')
    Beranda /
    <a href="{{ route('pengelola.kamar.index') }}" class="text-decoration-none text-secondary">Data Kamar</a> /
    <span class="fw-medium text-dark">{{ $kamar->no_kamar }}</span>
@endsection

@section('content')
<div class="app-page-head">
    <div class="app-page-head-copy">
        <div class="app-page-title-row">
            <h1 class="app-page-title">Kamar {{ $kamar->no_kamar }}</h1>
            <x-badge-status :status="$kamar->status_kamar" />
        </div>
        <p class="app-text-body text-secondary mb-0">
            {{ $kamar->tipe }} &middot; Kapasitas {{ $kamar->kapasitas }} orang
        </p>
    </div>

    <div class="app-action-buttons">
        <a href="{{ route('pengelola.kamar.index') }}" class="btn btn-outline-nestora">Kembali</a>
        <a href="{{ route('pengelola.kamar.edit', $kamar) }}" class="btn btn-nestora">Edit</a>
        @if ($kamar->bolehDihapus())
            <button type="button"
                    class="btn btn-outline-danger"
                    data-bs-toggle="modal"
                    data-bs-target="#hapusKamarDetailModal">
                Hapus
            </button>
        @else
            <button type="button"
                    class="btn btn-outline-danger"
                    disabled
                    title="Kamar berstatus {{ $kamar->status_kamar->label() }} tidak dapat dihapus">
                Hapus
            </button>
        @endif
    </div>
</div>

<div class="row g-3 g-lg-4">
    <div class="col-12 col-lg-7">
        <div class="card card-elevated h-100">
            <div class="card-body app-card-body">
                <div class="label-mono mb-3">Informasi Kamar</div>

                <dl class="row app-dl app-detail-text mb-0">
                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Nomor Kamar</dt>
                    <dd class="col-12 col-sm-8 fw-semibold mb-3 mb-sm-2">{{ $kamar->no_kamar }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Tipe Kamar</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2">{{ $kamar->tipe }}</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Kapasitas</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2">{{ $kamar->kapasitas }} orang</dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Status Kamar</dt>
                    <dd class="col-12 col-sm-8 mb-3 mb-sm-2">
                        <x-badge-status :status="$kamar->status_kamar" />
                    </dd>

                    <dt class="col-12 col-sm-4 text-secondary fw-normal mb-1 mb-sm-2">Fasilitas</dt>
                    <dd class="col-12 col-sm-8 mb-0">
                        @if (filled($kamar->fasilitas))
                            {!! nl2br(e($kamar->fasilitas)) !!}
                        @else
                            <span class="text-secondary">Tidak ada catatan fasilitas.</span>
                        @endif
                    </dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card card-elevated h-100">
            <div class="card-body app-card-body">
                <div class="label-mono mb-3">Tarif Sewa</div>

                <div class="d-flex flex-column gap-3">
                    @foreach (\App\Models\Kamar::periodeTarif() as $kolom => $label)
                        <div class="d-flex align-items-center justify-content-between gap-3 border-bottom pb-2">
                            <span class="text-secondary app-text-meta">Tarif {{ $label }}</span>
                            @if ($kamar->{$kolom} !== null)
                                <span class="fw-semibold">{{ \App\Models\Kamar::formatRupiah($kamar->{$kolom}) }}</span>
                            @else
                                <span class="text-secondary app-text-caption">Tidak ditawarkan</span>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if (! $kamar->bolehDihapus())
                    <div class="alert alert-light border mt-4 mb-0 py-2 px-3 app-text-meta">
                        Kamar berstatus <strong>{{ $kamar->status_kamar->label() }}</strong> tidak dapat dihapus.
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

@if ($kamar->bolehDihapus())
    <div class="modal fade" id="hapusKamarDetailModal" tabindex="-1" aria-labelledby="hapusKamarDetailLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius:.75rem">
                <div class="modal-header border-bottom">
                    <h2 class="modal-title h5 fw-semibold" id="hapusKamarDetailLabel">Hapus kamar?</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2 app-detail-text">
                        Anda akan menghapus kamar <strong>{{ $kamar->no_kamar }}</strong> ({{ $kamar->tipe }}, {{ $kamar->kapasitas }} orang).
                    </p>
                    <p class="text-danger mb-0 app-text-meta">
                        Tindakan ini tidak dapat dibatalkan.
                    </p>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-outline-nestora" data-bs-dismiss="modal">Batal</button>
                    <form method="POST" action="{{ route('pengelola.kamar.destroy', $kamar) }}">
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
