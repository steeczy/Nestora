@php
    // Satu-satunya sumber tautan WhatsApp adalah helper yang sudah ada. Bila
    // nomor publik kosong, tautan null dan seluruh komponen kontak (card
    // maupun tombol) tidak dirender.
    $tautanWhatsappMengambang = \App\Support\KontakWhatsapp::tautan();
@endphp

@if ($tautanWhatsappMengambang !== null)
    <div class="public-wa" data-wa>
        <div class="public-wa-teaser"
             id="publicWaTeaser"
             data-wa-teaser
             role="complementary"
             aria-label="Bantuan Nestora melalui WhatsApp"
             hidden>
            <div class="public-wa-card-header">
                <span class="public-wa-card-mark" aria-hidden="true">
                    @include('publik.partials.logo', ['markOnly' => true, 'svgClass' => 'public-wa-card-logo'])
                </span>

                <div class="public-wa-card-brand">
                    <p class="public-wa-card-title">Nestora</p>
                    <p class="public-wa-card-subtitle">Informasi kost &amp; pemesanan</p>
                </div>

                <button type="button"
                        class="public-wa-teaser-close"
                        data-wa-close
                        aria-label="Tutup bantuan WhatsApp">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>

            <div class="public-wa-card-body">
                <p class="public-wa-card-heading">Sedang mencari kamar?</p>
                <p class="public-wa-card-text">
                    Ada yang ingin ditanyakan tentang ketersediaan kamar, harga, atau proses pemesanan?
                </p>

                <a href="{{ $tautanWhatsappMengambang }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="public-wa-card-action">
                    <span aria-hidden="true">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor"><path d="M12.04 2C6.6 2 2.2 6.4 2.2 11.84c0 1.74.46 3.44 1.32 4.94L2 22l5.36-1.4a9.83 9.83 0 0 0 4.68 1.2c5.44 0 9.84-4.4 9.84-9.84S17.48 2 12.04 2zm0 17.9a8.05 8.05 0 0 1-4.1-1.12l-.3-.18-3.05.8.81-2.97-.2-.31a8.06 8.06 0 0 1-1.24-4.28c0-4.45 3.62-8.06 8.08-8.06s8.06 3.61 8.06 8.06-3.61 8.06-8.06 8.06zm4.42-6.04c-.24-.12-1.43-.7-1.65-.78-.22-.08-.38-.12-.54.12-.16.24-.62.78-.76.94-.14.16-.28.18-.52.06-.24-.12-1.02-.38-1.94-1.2-.72-.64-1.2-1.42-1.34-1.66-.14-.24-.02-.38.1-.5.12-.12.26-.3.38-.44.12-.14.16-.24.24-.4.08-.16.04-.3-.02-.42-.06-.12-.54-1.3-.74-1.78-.2-.46-.4-.4-.54-.4h-.46c-.16 0-.42.06-.64.3-.22.24-.84.82-.84 2s.86 2.32.98 2.48c.12.16 1.7 2.6 4.12 3.64.58.25 1.03.4 1.38.51.58.19 1.11.16 1.53.1.47-.07 1.43-.58 1.63-1.15.2-.57.2-1.06.14-1.16-.06-.1-.22-.16-.46-.28z"/></svg>
                    </span>
                    Mulai Percakapan
                </a>

                <p class="public-wa-card-note">Terhubung melalui WhatsApp</p>
            </div>
        </div>

        <a href="{{ $tautanWhatsappMengambang }}"
           target="_blank"
           rel="noopener noreferrer"
           class="public-wa-float"
           data-wa-open
           aria-label="Tanya Nestora melalui WhatsApp"
           aria-controls="publicWaTeaser">
            <span class="public-wa-float-icon" aria-hidden="true">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor"><path d="M12.04 2C6.6 2 2.2 6.4 2.2 11.84c0 1.74.46 3.44 1.32 4.94L2 22l5.36-1.4a9.83 9.83 0 0 0 4.68 1.2c5.44 0 9.84-4.4 9.84-9.84S17.48 2 12.04 2zm0 17.9a8.05 8.05 0 0 1-4.1-1.12l-.3-.18-3.05.8.81-2.97-.2-.31a8.06 8.06 0 0 1-1.24-4.28c0-4.45 3.62-8.06 8.08-8.06s8.06 3.61 8.06 8.06-3.61 8.06-8.06 8.06zm4.42-6.04c-.24-.12-1.43-.7-1.65-.78-.22-.08-.38-.12-.54.12-.16.24-.62.78-.76.94-.14.16-.28.18-.52.06-.24-.12-1.02-.38-1.94-1.2-.72-.64-1.2-1.42-1.34-1.66-.14-.24-.02-.38.1-.5.12-.12.26-.3.38-.44.12-.14.16-.24.24-.4.08-.16.04-.3-.02-.42-.06-.12-.54-1.3-.74-1.78-.2-.46-.4-.4-.54-.4h-.46c-.16 0-.42.06-.64.3-.22.24-.84.82-.84 2s.86 2.32.98 2.48c.12.16 1.7 2.6 4.12 3.64.58.25 1.03.4 1.38.51.58.19 1.11.16 1.53.1.47-.07 1.43-.58 1.63-1.15.2-.57.2-1.06.14-1.16-.06-.1-.22-.16-.46-.28z"/></svg>
            </span>
            <span class="public-wa-float-label">Tanya Nestora</span>
        </a>
    </div>
@endif
