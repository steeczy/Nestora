<section id="tentang" class="public-section public-about position-relative overflow-hidden">
    <div class="public-about-watermark d-none d-lg-block" aria-hidden="true">
        @include('publik.partials.logo', ['markOnly' => true, 'svgClass' => 'public-watermark-svg'])
    </div>
    <div class="container position-relative z-1">
        <div class="row align-items-center g-4 g-lg-5">
            <div class="col-lg-6">
                <div class="public-img-rounded overflow-hidden shadow-sm">
                    <img src="{{ asset('images/about-placeholder.jpg') }}" alt="Ilustrasi kamar tidur nyaman (placeholder)" class="img-fluid w-100" loading="lazy">
                </div>
            </div>
            <div class="col-lg-6">
                <span class="public-section-label">Tentang Nestora</span>
                <h2 class="public-section-title mt-2 mb-3">Lebih dari sekadar tempat tinggal.</h2>
                <p class="public-body-text mb-4">
                    Nestora membantu calon penghuni melihat informasi kamar yang tersedia dan membantu pengelola mengelola proses penyewaan dalam satu sistem. Kami menyederhanakan pengalaman mencari hunian harian, mingguan, maupun bulanan agar terasa lebih terarah dan nyaman.
                </p>
                <a href="#kamar" class="btn btn-public-primary rounded-pill px-4">
                    Lihat Kamar
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="ms-2"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                </a>
            </div>
        </div>
    </div>
</section>
