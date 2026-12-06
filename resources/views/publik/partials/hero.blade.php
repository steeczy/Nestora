<section class="public-hero position-relative d-flex flex-column justify-content-between">
    <div class="public-hero-bg" style="background-image: url('{{ asset('images/hero-placeholder.jpg') }}')" role="img" aria-label="Ilustrasi interior hunian hangat (placeholder)">
        <div class="public-hero-overlay"></div>
    </div>

    <div class="container position-relative z-1 text-center my-auto pt-5 pb-3">
        <h1 class="public-hero-title">NESTORA</h1>
        <p class="public-hero-tagline mx-auto" style="max-width:36rem">
            Temukan tempat tinggal yang terasa seperti rumah.
        </p>
        <a href="#kamar" class="btn btn-public-primary btn-lg rounded-pill px-4">
            Jelajahi Kamar
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="ms-2"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
        </a>
    </div>

    <div class="container position-relative z-1 pb-4 pb-lg-5">
        <div class="public-search-panel rounded-4 p-3 p-lg-4 shadow-sm">
            <form method="GET" action="{{ route('beranda') }}#kamar" class="row g-3 align-items-end">
                <div class="col-12 col-md-4">
                    <label for="periode" class="public-label d-block mb-2">Jenis Sewa</label>
                    <div class="input-group">
                        <span class="input-group-text bg-white border-0 ps-3 pe-0">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#536B56" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                        </span>
                        <select id="periode" name="periode" class="form-select border-0 shadow-none ps-2">
                            <option value="" {{ $filterPeriode === null || $filterPeriode === '' ? 'selected' : '' }}>Semua Periode</option>
                            <option value="harian" {{ $filterPeriode === 'harian' ? 'selected' : '' }}>Harian</option>
                            <option value="mingguan" {{ $filterPeriode === 'mingguan' ? 'selected' : '' }}>Mingguan</option>
                            <option value="bulanan" {{ $filterPeriode === 'bulanan' ? 'selected' : '' }}>Bulanan</option>
                        </select>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <label for="tipe" class="public-label d-block mb-2">Tipe Kamar</label>
                    <div class="input-group">
                        <span class="input-group-text bg-white border-0 ps-3 pe-0">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#536B56" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                        </span>
                        <select id="tipe" name="tipe" class="form-select border-0 shadow-none ps-2">
                            <option value="" {{ $filterTipe === null || $filterTipe === '' ? 'selected' : '' }}>Semua Tipe</option>
                            @foreach ($tipeList as $tipe)
                                <option value="{{ $tipe }}" {{ $filterTipe === $tipe ? 'selected' : '' }}>{{ $tipe }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <button type="submit" class="btn btn-public-primary w-100 rounded-3 py-2">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="me-2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                        Cari Kamar
                    </button>
                </div>
            </form>
        </div>
    </div>
</section>
