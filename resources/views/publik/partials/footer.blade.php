@php
    use App\Support\KontakWhatsapp;
    use App\Support\LokasiKost;

    $tautanWhatsappFooter = KontakWhatsapp::tautan();
    $tautanTelepon = KontakWhatsapp::tautanTelepon();
    $nomorTampil = KontakWhatsapp::tampilan();
    $alamatFooter = LokasiKost::alamat();
@endphp

<footer id="kontak" class="public-footer">
    <div class="container">
        <div class="row g-4 g-lg-5 py-5">
            <div class="col-lg-5">
                <a href="{{ route('beranda') }}" class="public-logo-footer d-inline-flex align-items-center gap-2 text-decoration-none mb-3">
                    @include('publik.partials.logo')
                </a>
                <p class="public-footer-tagline mb-0">
                    Kost dengan suasana hangat di tengah kota. Lihat kamar yang tersedia dan ajukan pemesanan langsung dari sini.
                </p>
            </div>

            <div class="col-6 col-lg-3">
                <div class="public-footer-label mb-3">Navigasi</div>
                <ul class="list-unstyled mb-0">
                    <li class="mb-2"><a href="{{ route('beranda') }}" class="public-footer-link">Beranda</a></li>
                    <li class="mb-2"><a href="#tentang" class="public-footer-link">Tentang</a></li>
                    <li class="mb-2"><a href="#kamar" class="public-footer-link">Kamar</a></li>
                    <li class="mb-2"><a href="#fasilitas" class="public-footer-link">Fasilitas</a></li>
                    <li class="mb-2"><a href="#lokasi" class="public-footer-link">Lokasi</a></li>
                    <li><a href="#faq" class="public-footer-link">FAQ</a></li>
                </ul>
            </div>

            <div class="col-6 col-lg-4">
                <div class="public-footer-label mb-3">Kontak</div>
                <ul class="list-unstyled mb-0">
                    @if ($alamatFooter !== null)
                        <li class="public-footer-contact mb-3">{{ $alamatFooter }}</li>
                    @endif

                    @if ($tautanTelepon !== null)
                        <li class="mb-2">
                            <a href="{{ $tautanTelepon }}" class="public-footer-link d-inline-flex align-items-center gap-2">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8.1 9.7a16 16 0 0 0 6 6l1.2-1.2a2 2 0 0 1 2.1-.5c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.9 2.2z"/></svg>
                                {{ $nomorTampil }}
                            </a>
                        </li>
                    @endif

                    @if ($tautanWhatsappFooter !== null)
                        <li class="mb-2">
                            <a href="{{ $tautanWhatsappFooter }}"
                               target="_blank"
                               rel="noopener noreferrer"
                               class="public-footer-link d-inline-flex align-items-center gap-2">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.04 2C6.6 2 2.2 6.4 2.2 11.84c0 1.74.46 3.44 1.32 4.94L2 22l5.36-1.4a9.83 9.83 0 0 0 4.68 1.2c5.44 0 9.84-4.4 9.84-9.84S17.48 2 12.04 2zm0 17.9a8.05 8.05 0 0 1-4.1-1.12l-.3-.18-3.05.8.81-2.97-.2-.31a8.06 8.06 0 0 1-1.24-4.28c0-4.45 3.62-8.06 8.08-8.06s8.06 3.61 8.06 8.06-3.61 8.06-8.06 8.06zm4.42-6.04c-.24-.12-1.43-.7-1.65-.78-.22-.08-.38-.12-.54.12-.16.24-.62.78-.76.94-.14.16-.28.18-.52.06-.24-.12-1.02-.38-1.94-1.2-.72-.64-1.2-1.42-1.34-1.66-.14-.24-.02-.38.1-.5.12-.12.26-.3.38-.44.12-.14.16-.24.24-.4.08-.16.04-.3-.02-.42-.06-.12-.54-1.3-.74-1.78-.2-.46-.4-.4-.54-.4h-.46c-.16 0-.42.06-.64.3-.22.24-.84.82-.84 2s.86 2.32.98 2.48c.12.16 1.7 2.6 4.12 3.64.58.25 1.03.4 1.38.51.58.19 1.11.16 1.53.1.47-.07 1.43-.58 1.63-1.15.2-.57.2-1.06.14-1.16-.06-.1-.22-.16-.46-.28z"/></svg>
                                WhatsApp
                            </a>
                        </li>
                    @endif

                    <li class="mb-2">
                        <x-tombol-akses class="public-footer-link" />
                    </li>

                    @auth
                        <li>
                            <form method="POST" action="{{ route('logout') }}" class="m-0">
                                @csrf
                                <button type="submit" class="public-footer-link border-0 bg-transparent p-0">Keluar</button>
                            </form>
                        </li>
                    @endauth
                </ul>
            </div>
        </div>

        <div class="public-footer-bottom py-4">
            <span style="font-size:.8125rem">&copy; {{ date('Y') }} Nestora. All rights reserved.</span>
        </div>
    </div>
</footer>
