@if (count($facilities) > 0)
    @php
        // Label fasilitas disimpan huruf kecil di database; tampilkan rapi tanpa
        // mengubah data. Singkatan umum tetap huruf besar semua.
        $rapi = static fn (string $teks): string => in_array(strtolower(trim($teks)), ['ac', 'tv', 'wifi', 'wc'], true)
            ? strtoupper(trim($teks))
            : ucwords(strtolower(trim($teks)));
    @endphp

    <section id="fasilitas" class="public-section public-facilities">
        <div class="container">
            <div class="row g-4 g-lg-5 align-items-start">
                <div class="col-lg-4">
                    <span class="public-section-label">Fasilitas</span>
                    <h2 class="public-section-title mt-2 mb-3">Fasilitas kamar yang tersedia.</h2>
                    <p class="public-body-text mb-0">
                        Daftar ini diambil langsung dari kamar yang saat ini kosong.
                    </p>
                </div>
                <div class="col-lg-8">
                    <div class="public-facility-grid">
                        @foreach (array_slice($facilities, 0, 6) as $fasilitas)
                            <div class="public-facility-item d-flex align-items-center gap-3 p-3 rounded-3">
                                <span class="public-facility-icon d-inline-flex align-items-center justify-content-center rounded-circle flex-shrink-0" aria-hidden="true">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                </span>
                                <span class="public-facility-label">{{ $rapi($fasilitas) }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>
@endif
