<section class="public-hero position-relative d-flex flex-column justify-content-between">
    <div class="public-hero-bg" style="background-image: url('{{ asset('images/hero-placeholder.jpg') }}')" role="img" aria-label="Ilustrasi interior hunian hangat (placeholder)">
        <div class="public-hero-overlay"></div>
    </div>

    <div class="container position-relative z-1 text-center my-auto pt-5 pb-3">
        <h1 class="public-hero-title">NESTORA</h1>
        <p class="public-hero-tagline mx-auto" style="max-width:36rem">
            Temukan tempat tinggal yang terasa seperti rumah.
        </p>

        <div class="public-hero-actions d-flex flex-wrap justify-content-center gap-2">
            <a href="#kamar" class="btn btn-public-primary btn-lg rounded-pill px-4">
                Jelajahi Kamar
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="ms-2" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
            </a>
            <a href="#lokasi" class="btn btn-public-ghost btn-lg rounded-pill px-4">
                Lihat Lokasi
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="ms-2" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
            </a>
        </div>

        @if ($tautanWhatsapp !== null)
            <a href="{{ $tautanWhatsapp }}"
               target="_blank"
               rel="noopener noreferrer"
               class="public-link public-hero-contact d-inline-flex align-items-center gap-1 text-decoration-none">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.5 8.5 0 0 1-12.6 7.4L3 20l1.1-5.4A8.5 8.5 0 1 1 21 11.5z"/></svg>
                Tanya via WhatsApp
            </a>
        @endif
    </div>

    <div class="container position-relative z-2 pb-4 pb-lg-5">
        <div class="public-search-panel rounded-4 p-3 p-lg-4 shadow-sm">
            <form method="GET" action="{{ route('beranda') }}#kamar" class="row g-3 align-items-end">
                <div class="col-12 col-md-4">
                    <div class="public-field">
                        <span id="periode-label" class="public-label d-block mb-2">Jenis Sewa</span>

                        <div class="public-dropdown" data-dropdown>
                            <select id="periode" name="periode" class="public-select-native" aria-labelledby="periode-label">
                                <option value="" {{ $filterPeriode === null || $filterPeriode === '' ? 'selected' : '' }}>Semua Periode</option>
                                <option value="harian" {{ $filterPeriode === 'harian' ? 'selected' : '' }}>Harian</option>
                                <option value="mingguan" {{ $filterPeriode === 'mingguan' ? 'selected' : '' }}>Mingguan</option>
                                <option value="bulanan" {{ $filterPeriode === 'bulanan' ? 'selected' : '' }}>Bulanan</option>
                            </select>

                            <button type="button" class="public-dropdown-trigger" role="combobox" aria-haspopup="listbox" aria-expanded="false" aria-controls="periode-menu" aria-labelledby="periode-label periode-value" hidden>
                                <span class="public-dropdown-icon" aria-hidden="true">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4.5" width="18" height="16" rx="2.5"/><line x1="16" y1="2.5" x2="16" y2="6.5"/><line x1="8" y1="2.5" x2="8" y2="6.5"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                </span>
                                <span id="periode-value" class="public-dropdown-value">Semua Periode</span>
                                <span class="public-dropdown-chevron" aria-hidden="true">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                                </span>
                            </button>

                            <ul id="periode-menu" class="public-dropdown-menu" role="listbox" aria-labelledby="periode-label" tabindex="-1" hidden>
                                @foreach (['' => 'Semua Periode', 'harian' => 'Harian', 'mingguan' => 'Mingguan', 'bulanan' => 'Bulanan'] as $nilai => $teks)
                                    <li id="periode-opt-{{ $loop->index }}" class="public-dropdown-option" role="option"
                                        data-value="{{ $nilai }}"
                                        aria-selected="{{ (string) $filterPeriode === (string) $nilai ? 'true' : 'false' }}">{{ $teks }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-md-4">
                    <div class="public-field">
                        <span id="tipe-label" class="public-label d-block mb-2">Tipe Kamar</span>

                        <div class="public-dropdown" data-dropdown>
                            <select id="tipe" name="tipe" class="public-select-native" aria-labelledby="tipe-label">
                                <option value="" {{ $filterTipe === null || $filterTipe === '' ? 'selected' : '' }}>Semua Tipe</option>
                                @foreach ($tipeList as $tipe)
                                    <option value="{{ $tipe }}" {{ $filterTipe === $tipe ? 'selected' : '' }}>{{ $tipe }}</option>
                                @endforeach
                            </select>

                            <button type="button" class="public-dropdown-trigger" role="combobox" aria-haspopup="listbox" aria-expanded="false" aria-controls="tipe-menu" aria-labelledby="tipe-label tipe-value" hidden>
                                <span class="public-dropdown-icon" aria-hidden="true">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11.5V19"/><path d="M21 19v-5a2.5 2.5 0 0 0-2.5-2.5h-13A2.5 2.5 0 0 0 3 14v5"/><path d="M3 19h18"/><path d="M7 11.5V8a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v3.5"/></svg>
                                </span>
                                <span id="tipe-value" class="public-dropdown-value">Semua Tipe</span>
                                <span class="public-dropdown-chevron" aria-hidden="true">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                                </span>
                            </button>

                            <ul id="tipe-menu" class="public-dropdown-menu" role="listbox" aria-labelledby="tipe-label" tabindex="-1" hidden>
                                <li id="tipe-opt-0" class="public-dropdown-option" role="option" data-value=""
                                    aria-selected="{{ $filterTipe === null || $filterTipe === '' ? 'true' : 'false' }}">Semua Tipe</li>
                                @foreach ($tipeList as $tipe)
                                    <li id="tipe-opt-{{ $loop->index + 1 }}" class="public-dropdown-option" role="option"
                                        data-value="{{ $tipe }}"
                                        aria-selected="{{ $filterTipe === $tipe ? 'true' : 'false' }}">{{ $tipe }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-md-4">
                    <button type="submit" class="btn btn-public-primary w-100 rounded-3 py-2 public-search-submit">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="me-2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                        Cari Kamar
                    </button>
                </div>
            </form>
        </div>
    </div>
</section>
