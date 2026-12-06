<nav id="publicNavbar" class="public-navbar fixed-top">
    <div class="container-fluid px-3 px-md-4 px-xl-5">
        <div class="public-navbar-inner py-3">
            <a href="{{ route('beranda') }}" class="public-logo d-inline-flex align-items-center text-decoration-none" aria-label="Beranda Nestora">
                @include('publik.partials.logo', ['markOnly' => true])
            </a>

            <button class="public-menu-toggle d-lg-none ms-auto" type="button" aria-label="Buka menu" aria-expanded="false" aria-controls="publicNavMenu">
                <span></span>
                <span></span>
                <span></span>
            </button>

            <div id="publicNavMenu" class="public-nav-menu d-none d-lg-flex align-items-center justify-content-lg-center">
                <a class="public-nav-link" href="{{ route('beranda') }}">Beranda</a>
                <a class="public-nav-link" href="#kamar">Kamar</a>
                <a class="public-nav-link" href="#tentang">Tentang</a>
                <a class="public-nav-link" href="#kontak">Kontak</a>
                <a href="{{ route('login') }}" class="btn btn-public-outline btn-sm rounded-pill px-4 public-nav-login-mobile d-lg-none">Login</a>
            </div>

            <div class="d-none d-lg-flex justify-content-end">
                <a href="{{ route('login') }}" class="btn btn-public-outline btn-sm rounded-pill px-4">Login</a>
            </div>
        </div>
    </div>
</nav>
