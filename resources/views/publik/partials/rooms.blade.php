<section id="kamar" class="public-section public-rooms">
    <div class="container">
        <div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4 mb-lg-5">
            <div>
                <span class="public-section-label">Pilihan Kamar</span>
                <h2 class="public-section-title mt-2 mb-0">Temukan kamar yang cocok untukmu.</h2>
            </div>
            <button type="button" class="public-link public-link-disabled border-0 bg-transparent p-0 d-inline-flex align-items-center gap-1" disabled aria-disabled="true" title="Katalog lengkap segera hadir">
                Lihat Semua Kamar
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
            </button>
        </div>

        @if ($kamarList->isEmpty())
            <div class="public-empty-state text-center rounded-4 p-5">
                <div class="public-empty-icon mx-auto mb-3 d-inline-flex align-items-center justify-content-center rounded-circle">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                </div>
                <h3 class="h5 fw-semibold mb-2">Belum ada kamar tersedia.</h3>
                <p class="public-body-text mb-0 mx-auto" style="max-width:28rem">
                    Saat ini tidak ada kamar dengan status kosong yang sesuai filter. Silakan hubungi pengelola untuk informasi lebih lanjut.
                </p>
            </div>
        @else
            <div class="row g-4">
                @foreach ($kamarList as $kamar)
                    <div class="col-12 col-md-6 col-lg-4">
                        <article class="public-room-card h-100 rounded-4 overflow-hidden shadow-sm bg-white" data-reveal>
                            <div class="public-room-img position-relative">
                                <img src="{{ asset('images/room-placeholder.jpg') }}" alt="Ilustrasi kamar {{ $kamar->no_kamar }} (placeholder)" class="w-100 h-100 object-fit-cover" loading="lazy">
                                <span class="public-room-badge position-absolute top-0 start-0 m-3">Tersedia</span>
                            </div>
                            <div class="p-4">
                                <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                    <div>
                                        <h3 class="h5 fw-semibold mb-1">Kamar {{ $kamar->no_kamar }}</h3>
                                        <p class="public-body-small text-secondary mb-0">{{ $kamar->tipe }} &middot; {{ $kamar->kapasitas }} orang</p>
                                    </div>
                                    <a href="{{ route('pemesanan.create', $kamar) }}"
                                       class="public-room-action rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0"
                                       title="Ajukan pemesanan kamar {{ $kamar->no_kamar }}"
                                       aria-label="Ajukan pemesanan kamar {{ $kamar->no_kamar }}">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                                    </a>
                                </div>

                                @if (filled($kamar->fasilitas))
                                    <p class="public-body-small text-secondary mb-3" style="font-size:.8125rem">{{ Str::limit($kamar->fasilitas, 80) }}</p>
                                @endif

                                <div class="d-flex flex-wrap gap-2 mb-3">
                                    @foreach ($kamar->tarifTersedia() as $label => $harga)
                                        <span class="public-price-chip">{{ $label }} {{ $harga }}</span>
                                    @endforeach
                                </div>
                            </div>
                        </article>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</section>
