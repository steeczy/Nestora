<footer id="kontak" class="public-footer">
    <div class="public-closing-band">
        <div class="container text-center">
            <div class="public-closing-mark d-inline-flex justify-content-center align-items-center" aria-hidden="true">
                @include('publik.partials.logo', ['markOnly' => true, 'svgClass' => 'public-closing-svg', 'drawable' => true])
            </div>
        </div>
    </div>

    <div class="container">
        <div class="row g-4 py-5">
            <div class="col-lg-4">
                <a href="{{ route('beranda') }}" class="public-logo-footer d-inline-flex align-items-center gap-2 text-decoration-none mb-3">
                    @include('publik.partials.logo')
                </a>
                <p class="public-footer-tagline mb-0"></p>
            </div>
            <div class="col-6 col-lg-3">
                <div class="public-footer-label mb-3">Navigasi</div>
                <ul class="list-unstyled mb-0">
                    <li class="mb-2"><a href="{{ route('beranda') }}" class="public-footer-link">Beranda</a></li>
                    <li class="mb-2"><a href="#kamar" class="public-footer-link">Kamar</a></li>
                    <li class="mb-2"><a href="#tentang" class="public-footer-link">Tentang</a></li>
                    <li><a href="#kontak" class="public-footer-link">Kontak</a></li>
                </ul>
            </div>
            <div class="col-6 col-lg-5 d-flex flex-column align-items-start align-items-lg-end">
                <div class="public-footer-label mb-3">Akses</div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <x-tombol-akses class="btn btn-public-outline-light btn-sm rounded-pill px-4" />

                    @auth
                        <form method="POST" action="{{ route('logout') }}" class="m-0">
                            @csrf
                            <button type="submit" class="btn btn-public-outline-light btn-sm rounded-pill px-4">Keluar</button>
                        </form>
                    @endauth
                </div>
            </div>
        </div>
        <div class="public-footer-bottom py-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span style="font-size:.8125rem">&copy; {{ date('Y') }} Nestora. All rights reserved.</span>
            <span style="font-size:.8125rem">Ilustrasi foto bersifat placeholder.</span>
        </div>
    </div>
</footer>
