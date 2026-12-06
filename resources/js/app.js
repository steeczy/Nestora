import './bootstrap';
import 'bootstrap';

/**
 * Landing page publik Nestora — perilaku navbar, menu mobile, dan reveal closing brand mark.
 */
document.addEventListener('DOMContentLoaded', function () {
    const navbar = document.getElementById('publicNavbar');
    const menuToggle = document.querySelector('.public-menu-toggle');
    const navMenu = document.getElementById('publicNavMenu');

    if (navbar) {
        const toggleScrolled = () => {
            if (window.scrollY > 24) {
                navbar.classList.add('scrolled');
            } else {
                navbar.classList.remove('scrolled');
            }
        };

        toggleScrolled();
        window.addEventListener('scroll', toggleScrolled, { passive: true });
    }

    if (menuToggle && navMenu) {
        menuToggle.addEventListener('click', function () {
            const expanded = menuToggle.getAttribute('aria-expanded') === 'true';
            menuToggle.setAttribute('aria-expanded', String(! expanded));
            navMenu.classList.toggle('mobile-open');
        });
    }

    // Smooth scroll untuk anchor link.
    document.querySelectorAll('a[href^="#"]').forEach(function (anchor) {
        anchor.addEventListener('click', function (event) {
            const targetId = anchor.getAttribute('href');
            if (! targetId || targetId === '#') {
                return;
            }

            const target = document.querySelector(targetId);
            if (target) {
                event.preventDefault();
                target.scrollIntoView({ behavior: 'smooth', block: 'start' });

                // Tutup menu mobile jika terbuka.
                if (navMenu && navMenu.classList.contains('mobile-open')) {
                    navMenu.classList.remove('mobile-open');
                    menuToggle?.setAttribute('aria-expanded', 'false');
                }
            }
        });
    });

    // Closing brand reveal: stroke drawing + fade/scale, dijalankan sekali.
    const closingMark = document.querySelector('.public-closing-mark');
    if (closingMark) {
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        if (reducedMotion || ! ('IntersectionObserver' in window)) {
            closingMark.classList.add('is-visible');
        } else {
            closingMark.classList.add('is-pending');

            const reveal = function () {
                closingMark.classList.remove('is-pending');
                closingMark.classList.add('is-visible');
            };

            const observer = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting) {
                        reveal();
                        observer.disconnect();
                    }
                });
            }, { threshold: 0.35 });

            observer.observe(closingMark);
        }
    }
});
