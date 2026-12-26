@php
    use App\Support\LokasiKost;

    $namaLokasi = LokasiKost::nama();
    $alamatLokasi = LokasiKost::alamat();
    $embed = LokasiKost::embed();
    $rute = LokasiKost::rute();
    $peta = LokasiKost::peta();
@endphp

<section id="lokasi" class="public-section public-location">
    <div class="container">
        <div class="row g-4 g-lg-5 align-items-center">
            <div class="col-lg-5">
                <span class="public-section-label">Lokasi</span>
                <h2 class="public-section-title mt-2 mb-3">Temukan Lokasi Nestora</h2>
                <p class="public-body-text mb-4">
                    Lihat posisi kost di peta dan siapkan petunjuk arah sebelum berkunjung.
                </p>

                <dl class="public-location-meta mb-4">
                    @if ($namaLokasi !== null)
                        <div class="public-location-meta-row">
                            <dt>Nama</dt>
                            <dd>{{ $namaLokasi }}</dd>
                        </div>
                    @endif

                    @if ($alamatLokasi !== null)
                        <div class="public-location-meta-row">
                            <dt>Alamat</dt>
                            <dd>{{ $alamatLokasi }}</dd>
                        </div>
                    @endif
                </dl>

                <div class="d-flex flex-wrap gap-2">
                    @if ($rute !== null)
                        <a href="{{ $rute }}"
                           target="_blank"
                           rel="noopener noreferrer"
                           class="btn btn-public-primary rounded-pill px-4">
                            Lihat Rute di Google Maps
                        </a>
                    @endif

                    @if ($peta !== null)
                        <a href="{{ $peta }}"
                           target="_blank"
                           rel="noopener noreferrer"
                           class="btn btn-public-outline rounded-pill px-4">
                            Buka di Google Maps
                        </a>
                    @endif
                </div>
            </div>

            <div class="col-lg-7">
                @if ($embed !== null)
                    <div class="public-location-map">
                        <iframe src="{{ $embed }}"
                                title="Peta lokasi {{ $namaLokasi ?? 'Nestora' }}"
                                loading="lazy"
                                referrerpolicy="no-referrer-when-downgrade"
                                allowfullscreen></iframe>
                    </div>
                @else
                    <div class="public-location-map public-location-map-empty">
                        <p class="public-body-text mb-2">Peta belum tersedia.</p>
                        <p class="public-body-small text-secondary mb-0">{{ $alamatLokasi }}</p>
                    </div>
                @endif
            </div>
        </div>
    </div>
</section>
