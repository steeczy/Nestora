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

    // Custom dropdown panel pencarian: upgrade native <select> menjadi listbox.
    document.querySelectorAll('.public-dropdown[data-dropdown]').forEach(function (root) {
        const select = root.querySelector('.public-select-native');
        const trigger = root.querySelector('.public-dropdown-trigger');
        const menu = root.querySelector('.public-dropdown-menu');
        const valueLabel = root.querySelector('.public-dropdown-value');

        if (! select || ! trigger || ! menu || ! valueLabel) {
            return;
        }

        const options = Array.from(menu.querySelectorAll('.public-dropdown-option'));
        let activeIndex = options.findIndex(function (option) {
            return option.getAttribute('aria-selected') === 'true';
        });
        if (activeIndex < 0) {
            activeIndex = 0;
        }

        const syncLabel = function () {
            const selected = options.find(function (option) {
                return option.getAttribute('aria-selected') === 'true';
            });
            valueLabel.textContent = selected ? selected.textContent.trim() : '';
        };

        const setExpanded = function (expanded) {
            trigger.setAttribute('aria-expanded', String(expanded));
            root.classList.toggle('is-open', expanded);
            menu.hidden = ! expanded;

            if (expanded) {
                highlight(activeIndex, true);
            } else {
                trigger.removeAttribute('aria-activedescendant');
            }
        };

        // Sorot opsi untuk navigasi keyboard; aria-selected tetap menandai nilai terpilih.
        const highlight = function (index, scrollIntoView) {
            activeIndex = Math.min(Math.max(index, 0), options.length - 1);

            options.forEach(function (option, i) {
                option.classList.toggle('is-active', i === activeIndex);
            });

            const active = options[activeIndex];
            if (active) {
                trigger.setAttribute('aria-activedescendant', active.id);
                if (scrollIntoView) {
                    active.scrollIntoView({ block: 'nearest' });
                }
            }
        };

        const commit = function (option) {
            options.forEach(function (candidate) {
                candidate.setAttribute('aria-selected', String(candidate === option));
            });

            select.value = option.dataset.value ?? '';
            activeIndex = options.indexOf(option);
            syncLabel();
            setExpanded(false);
            trigger.focus();
        };

        // Sembunyikan native select (tetap jadi sumber nilai GET) dan tampilkan trigger kustom.
        select.classList.add('public-select-visually-hidden');
        select.tabIndex = -1;
        select.setAttribute('aria-hidden', 'true');
        select.setAttribute('tabindex', '-1');
        trigger.hidden = false;
        syncLabel();

        trigger.addEventListener('click', function () {
            setExpanded(trigger.getAttribute('aria-expanded') !== 'true');
        });

        trigger.addEventListener('keydown', function (event) {
            const isOpen = trigger.getAttribute('aria-expanded') === 'true';

            switch (event.key) {
                case 'ArrowDown':
                case 'ArrowUp':
                case 'Home':
                case 'End':
                    event.preventDefault();

                    if (! isOpen) {
                        setExpanded(true);
                        highlight(activeIndex, true);
                        return;
                    }

                    if (event.key === 'ArrowDown') {
                        highlight(activeIndex + 1, true);
                    } else if (event.key === 'ArrowUp') {
                        highlight(activeIndex - 1, true);
                    } else if (event.key === 'Home') {
                        highlight(0, true);
                    } else {
                        highlight(options.length - 1, true);
                    }
                    return;

                case 'Enter':
                case ' ':
                    event.preventDefault();

                    if (! isOpen) {
                        setExpanded(true);
                        highlight(activeIndex, true);
                    } else if (options[activeIndex]) {
                        commit(options[activeIndex]);
                    }
                    return;

                case 'Escape':
                    if (isOpen) {
                        event.preventDefault();
                        setExpanded(false);
                    }
                    return;

                case 'Tab':
                    if (isOpen) {
                        setExpanded(false);
                    }
            }
        });

        options.forEach(function (option) {
            option.addEventListener('click', function () {
                commit(option);
            });

            option.addEventListener('mouseenter', function () {
                highlight(options.indexOf(option), false);
            });
        });

        document.addEventListener('click', function (event) {
            if (! root.contains(event.target)) {
                setExpanded(false);
            }
        });
    });

    // Reveal closing brand mark: stroke drawing + fade/scale, dijalankan sekali.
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

    // Teaser WhatsApp: muncul setelah pengunjung sedikit menggulir, bisa ditutup,
    // dan tidak muncul lagi pada sesi ini setelah ditutup.
    const waRoot = document.querySelector('[data-wa]');
    const waTeaser = waRoot ? waRoot.querySelector('[data-wa-teaser]') : null;

    if (waTeaser) {
        const kunciTeaser = 'nestora-wa-teaser-ditutup';
        let sudahDitutup = false;

        try {
            sudahDitutup = window.sessionStorage.getItem(kunciTeaser) === '1';
        } catch (e) {
            sudahDitutup = false;
        }

        const tampilkanTeaser = function () {
            if (sudahDitutup || ! waTeaser.hidden) {
                return;
            }

            waTeaser.hidden = false;
            requestAnimationFrame(function () {
                waTeaser.classList.add('is-visible');
            });
        };

        if (! sudahDitutup) {
            const picu = function () {
                if (window.scrollY > 320) {
                    tampilkanTeaser();
                    window.removeEventListener('scroll', picu);
                }
            };

            window.addEventListener('scroll', picu, { passive: true });
            picu();
        }

        const tutup = waRoot.querySelector('[data-wa-close]');
        if (tutup) {
            tutup.addEventListener('click', function () {
                sudahDitutup = true;
                waTeaser.classList.remove('is-visible');
                waTeaser.hidden = true;

                try {
                    window.sessionStorage.setItem(kunciTeaser, '1');
                } catch (e) {
                    // Mode privat bisa menolak sessionStorage; teaser tetap tertutup.
                }
            });
        }

        // Setelah ditutup, tombol WhatsApp membuka kembali teaser alih-alih
        // langsung keluar dari halaman. Saat teaser masih terbuka, klik tetap
        // membuka chat seperti biasa.
        const bukaUlang = waRoot.querySelector('[data-wa-open]');
        if (bukaUlang) {
            bukaUlang.addEventListener('click', function (event) {
                if (! sudahDitutup) {
                    return;
                }

                event.preventDefault();
                sudahDitutup = false;
                waTeaser.hidden = false;

                requestAnimationFrame(function () {
                    waTeaser.classList.add('is-visible');
                });

                try {
                    window.sessionStorage.removeItem(kunciTeaser);
                } catch (e) {
                    // Diabaikan; teaser tetap tampil pada halaman ini.
                }
            });
        }
    }

    // ---- Landing page: scroll reveal, active nav, dan micro-interaction ----
    if (! document.body.classList.contains('nestora-public')) {
        return;
    }

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const supportsObserver = 'IntersectionObserver' in window;

    // Scroll reveal bertahap per section. Tanpa JS atau dengan reduced-motion,
    // konten tetap tampil penuh karena kelas penanda tidak pernah ditambahkan.
    const revealTargets = document.querySelectorAll('[data-reveal]');

    if (revealTargets.length > 0 && supportsObserver && ! reducedMotion) {
        document.body.classList.add('js-reveal-ready');

        const revealObserver = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (! entry.isIntersecting) {
                    return;
                }

                entry.target.classList.add('is-revealed');
                revealObserver.unobserve(entry.target);
            });
        }, { threshold: 0.15, rootMargin: '0px 0px -10% 0px' });

        revealTargets.forEach(function (target, index) {
            // Stagger kecil antar elemen bersaudara agar tidak terasa serentak.
            const delay = Math.min(Number(target.dataset.revealDelay ?? index % 4) * 90, 360);
            target.style.transitionDelay = delay + 'ms';
            revealObserver.observe(target);
        });
    }

    // Active navigation state mengikuti section yang sedang terlihat.
    const navLinks = Array.prototype.slice.call(document.querySelectorAll('[data-nav-section]'));
    const navSections = navLinks
        .map(function (link) {
            const id = link.dataset.navSection;
            return id === 'beranda' ? null : document.getElementById(id);
        })
        .filter(Boolean);

    if (navLinks.length > 0 && navSections.length > 0 && supportsObserver) {
        const setActive = function (id) {
            navLinks.forEach(function (link) {
                const active = link.dataset.navSection === id;
                link.classList.toggle('is-active', active);
                if (active) {
                    link.setAttribute('aria-current', 'true');
                } else {
                    link.removeAttribute('aria-current');
                }
            });
        };

        const sectionObserver = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    setActive(entry.target.id);
                }
            });
        }, { rootMargin: '-45% 0px -45% 0px', threshold: 0 });

        navSections.forEach(function (section) {
            sectionObserver.observe(section);
        });

        // Kembali ke Beranda saat pengunjung di bagian paling atas.
        window.addEventListener('scroll', function () {
            if (window.scrollY < 120) {
                setActive('beranda');
            }
        }, { passive: true });

        // Tanpa ini, tautan Beranda tetap tanpa state aktif sampai scroll pertama.
        if (window.scrollY < 120) {
            setActive('beranda');
        }
    }
});
