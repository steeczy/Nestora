@if (count($facilities) > 0)
    <section class="public-section public-facilities">
        <div class="container">
            <div class="row g-4 align-items-center">
                <div class="col-lg-4">
                    <span class="public-section-label">Fasilitas</span>
                    <h2 class="public-section-title mt-2 mb-3">Fasilitas yang tersedia di kamar pilihan.</h2>
                    <p class="public-body-text mb-0">Informasi berikut diambil dari data kamar yang saat ini tersedia.</p>
                </div>
                <div class="col-lg-8">
                    <div class="row g-3">
                        @foreach (array_slice($facilities, 0, 6) as $fasilitas)
                            <div class="col-6 col-md-4">
                                <div class="public-facility-item d-flex align-items-center gap-3 p-3 rounded-3 h-100">
                                    <span class="public-facility-icon d-inline-flex align-items-center justify-content-center rounded-circle flex-shrink-0">
                                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                    </span>
                                    <span class="fw-medium" style="font-size:.9375rem">{{ $fasilitas }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>
@endif
