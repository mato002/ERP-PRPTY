import './swal-init';
import * as Turbo from '@hotwired/turbo';
import Alpine from 'alpinejs';

Turbo.start();

function ensureFontAwesomeStylesheet() {
    if (document.querySelector('link[data-fontawesome-free]')) return;

    const stylesheet = document.createElement('link');
    stylesheet.rel = 'stylesheet';
    stylesheet.href = new URL('/vendor/fontawesome/css/all.min.css?v=20261202', window.location.origin).href;
    stylesheet.dataset.fontawesomeFree = 'true';
    document.head.append(stylesheet);
}

ensureFontAwesomeStylesheet();
document.addEventListener('turbo:load', ensureFontAwesomeStylesheet);
document.addEventListener('turbo:frame-load', ensureFontAwesomeStylesheet);

function targetPublicNavigation() {
    // Footer links should perform a normal page navigation. Loading them into
    // the marketing content frame can make a click look like it did nothing
    // when a destination changes the page shell (for example, legal pages).
    document.querySelectorAll('footer a[href]').forEach((link) => {
        link.dataset.turbo = 'false';
        link.removeAttribute('data-turbo-frame');
    });

    document.querySelectorAll('.site-header a[href], .site-footer a[href], header a[href], footer a[href]').forEach((link) => {
        if (link.target || link.hasAttribute('download') || link.dataset.turbo === 'false') return;

        let url;
        try { url = new URL(link.href, window.location.href); } catch { return; }
        if (url.origin !== window.location.origin || url.hash && url.pathname === window.location.pathname) return;

        const leavesMarketingSite = /(?:^|\/)(?:login|agent-signup|signup|checkout)\/?$/.test(url.pathname);
        link.dataset.turboFrame = leavesMarketingSite ? '_top' : 'public-main';
    });
}

document.addEventListener('turbo:load', targetPublicNavigation);
document.addEventListener('turbo:frame-load', targetPublicNavigation);
document.addEventListener('DOMContentLoaded', targetPublicNavigation, { once: true });

document.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-website-qr-print]') : null;
    if (!button) return;

    const popup = window.open('', '_blank', 'width=520,height=640');
    if (!popup) return;

    const brandName = button.dataset.brandName || 'Our website';
    const url = button.dataset.qrUrl || window.location.origin;
    const title = popup.document.createElement('title');
    title.textContent = `${brandName} website QR`;
    const style = popup.document.createElement('style');
    style.textContent = 'body{font:16px Arial,sans-serif;text-align:center;padding:36px;color:#102e2a}img{width:300px;height:300px}h1{font-size:24px}p{font-size:14px;overflow-wrap:anywhere}';
    const heading = popup.document.createElement('h1');
    heading.textContent = `Visit ${brandName}`;
    const image = popup.document.createElement('img');
    image.src = button.dataset.qrImage || '';
    image.alt = 'QR code linking to the website';
    const prompt = popup.document.createElement('p');
    prompt.textContent = 'Scan to visit our website';
    const address = popup.document.createElement('p');
    address.textContent = url;

    popup.document.head.replaceChildren(title, style);
    popup.document.body.replaceChildren(heading, image, prompt, address);
    const print = () => {
        popup.focus();
        popup.print();
    };
    image.addEventListener('load', print, { once: true });
    if (image.complete) print();
});

function initializePlatformPage() {
    const menuButton = document.getElementById('menu-toggle');
    const menu = document.getElementById('main-nav');
    if (menuButton && menu && menuButton.dataset.turboReady !== 'true') {
        menuButton.dataset.turboReady = 'true';
        const setMenuOpen = (open) => {
            menu.classList.toggle('is-open', open);
            menuButton.setAttribute('aria-expanded', String(open));
            menuButton.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
        };
        menuButton.addEventListener('click', () => {
            setMenuOpen(!menu.classList.contains('is-open'));
        });
        menu.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => setMenuOpen(false)));
        window.addEventListener('scroll', () => {
            if (menu.classList.contains('is-open')) setMenuOpen(false);
        }, { passive: true });
        document.addEventListener('click', (event) => {
            if (menu.classList.contains('is-open') && !menu.contains(event.target) && !menuButton.contains(event.target)) {
                setMenuOpen(false);
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && menu.classList.contains('is-open')) setMenuOpen(false);
        });
    }

    if (window.__platformHeroInterval) window.clearInterval(window.__platformHeroInterval);
    window.__platformHeroInterval = null;
    const slides = [...document.querySelectorAll('.hero-slide')];
    const dots = [...document.querySelectorAll('.slide-dot')];
    if (slides.length < 2) return;

    let current = Math.max(0, slides.findIndex((slide) => slide.classList.contains('is-active')));
    const show = (index) => {
        current = (index + slides.length) % slides.length;
        slides.forEach((slide, i) => slide.classList.toggle('is-active', i === current));
        dots.forEach((dot, i) => {
            dot.classList.toggle('is-active', i === current);
            dot.setAttribute('aria-current', i === current ? 'true' : 'false');
        });
        const title = document.querySelector('[data-hero-title]');
        const caption = document.querySelector('[data-hero-caption]');
        const count = document.querySelector('[data-hero-count]');
        if (title) title.textContent = slides[current].dataset.title;
        if (caption) caption.textContent = slides[current].dataset.caption;
        if (count) count.textContent = `0${current + 1} / 0${slides.length}`;
    };
    dots.forEach((dot, i) => {
        if (dot.dataset.turboReady === 'true') return;
        dot.dataset.turboReady = 'true';
        dot.addEventListener('click', () => show(i));
    });
    const nextButton = document.querySelector('[data-slide-next]');
    const previousButton = document.querySelector('[data-slide-prev]');
    if (nextButton && nextButton.dataset.turboReady !== 'true') {
        nextButton.dataset.turboReady = 'true';
        nextButton.addEventListener('click', () => show(current + 1));
    }
    if (previousButton && previousButton.dataset.turboReady !== 'true') {
        previousButton.dataset.turboReady = 'true';
        previousButton.addEventListener('click', () => show(current - 1));
    }
    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        window.__platformHeroInterval = window.setInterval(() => show(current + 1), 6500);
    }
}

document.addEventListener('turbo:load', initializePlatformPage);
document.addEventListener('turbo:frame-load', initializePlatformPage);
document.addEventListener('DOMContentLoaded', initializePlatformPage, { once: true });

/**
 * Lightweight public-site interactivity — loaded only on marketing pages.
 * Rehydrates public page interactions after Turbo frame navigation.
 */
document.addEventListener('alpine:init', () => {
    const loadSavedIds = () => {
        try {
            const raw = localStorage.getItem('public.savedListings');
            const parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed.map(String) : [];
        } catch {
            return [];
        }
    };

    Alpine.store('publicFavorites', {
        ids: loadSavedIds(),
        isSaved(id) {
            return this.ids.includes(String(id));
        },
        toggle(id) {
            const key = String(id);
            if (this.isSaved(key)) {
                this.ids = this.ids.filter((x) => x !== key);
            } else {
                this.ids = [...this.ids, key];
            }
            try {
                localStorage.setItem('public.savedListings', JSON.stringify(this.ids));
            } catch {
                // private mode
            }
        },
    });

    Alpine.data('propertyCardCarousel', (media = []) => {
        const items = (Array.isArray(media) ? media : [])
            .map((item) => {
                if (typeof item === 'string' && item) {
                    return { url: item, type: 'image' };
                }
                if (item && typeof item === 'object' && item.url) {
                    return {
                        url: String(item.url),
                        type: item.type === 'video' ? 'video' : 'image',
                    };
                }
                return null;
            })
            .filter(Boolean);

        return {
            items,
            index: 0,
            get hasMultiple() {
                return this.items.length > 1;
            },
            get current() {
                return this.items[this.index] || null;
            },
            next(event) {
                event?.preventDefault?.();
                event?.stopPropagation?.();
                if (!this.hasMultiple) return;
                this.index = (this.index + 1) % this.items.length;
            },
            prev(event) {
                event?.preventDefault?.();
                event?.stopPropagation?.();
                if (!this.hasMultiple) return;
                this.index = (this.index - 1 + this.items.length) % this.items.length;
            },
            goTo(i, event) {
                event?.preventDefault?.();
                event?.stopPropagation?.();
                this.index = i;
            },
        };
    });

    Alpine.data('propertyGallery', (media = []) => {
        const items = (Array.isArray(media) ? media : [])
            .map((item) => {
                if (typeof item === 'string' && item) {
                    return { url: item, type: 'image' };
                }
                if (item && typeof item === 'object' && item.url) {
                    return {
                        url: String(item.url),
                        type: item.type === 'video' ? 'video' : 'image',
                    };
                }
                return null;
            })
            .filter(Boolean);

        return {
            items,
            lightboxOpen: false,
            lightboxIndex: 0,
            get current() {
                return this.items[this.lightboxIndex] || null;
            },
            openAt(i) {
                if (!this.items.length) return;
                this.lightboxIndex = Math.max(0, Math.min(i, this.items.length - 1));
                this.lightboxOpen = true;
                document.body.classList.add('public-lightbox-open');
            },
            close() {
                this.lightboxOpen = false;
                document.body.classList.remove('public-lightbox-open');
            },
            next() {
                if (!this.items.length) return;
                this.lightboxIndex = (this.lightboxIndex + 1) % this.items.length;
            },
            prev() {
                if (!this.items.length) return;
                this.lightboxIndex = (this.lightboxIndex - 1 + this.items.length) % this.items.length;
            },
        };
    });

    Alpine.data('heroSearchToggle', () => ({
        listingType: 'rent',
    }));

    Alpine.data('applyLocationCascade', (listings = [], initial = {}) => {
        const rentBands = [10000, 15000, 20000, 30000, 50000, 80000, 120000];
        const layoutLabel = (key) => ({
            0: 'Studio / bedsitter',
            1: '1 bedroom',
            2: '2 bedrooms',
            '3plus': '3+ bedrooms',
        }[key] || 'Any layout');
        const layoutKey = (bedrooms) => {
            const n = Number(bedrooms);
            if (n <= 0) return '0';
            if (n >= 3) return '3plus';
            return String(n);
        };
        const uniqueBy = (rows, keyFn) => {
            const seen = new Map();
            rows.forEach((row) => {
                const key = keyFn(row);
                if (!seen.has(key)) seen.set(key, row);
            });
            return [...seen.values()];
        };

        return {
            listings: Array.isArray(listings) ? listings : [],
            city: initial.city || '',
            area: initial.area || '',
            property_id: initial.property_id ? String(initial.property_id) : '',
            unit_type: initial.unit_type || '',
            bedrooms: initial.bedrooms || 'any',
            max_rent: initial.max_rent ? String(initial.max_rent) : '',
            filteredBy(level) {
                return this.listings.filter((row) => {
                    if (level >= 1 && this.city && row.city !== this.city) return false;
                    if (level >= 2 && this.area && row.area !== this.area) return false;
                    if (level >= 3 && this.property_id && String(row.property_id) !== this.property_id) return false;
                    if (level >= 4 && this.unit_type && row.unit_type !== this.unit_type) return false;
                    if (level >= 5 && this.bedrooms && this.bedrooms !== 'any') {
                        if (layoutKey(row.bedrooms) !== this.bedrooms) return false;
                    }
                    return true;
                });
            },
            get cities() {
                return uniqueBy(this.listings, (row) => row.city)
                    .map((row) => {
                        const count = this.listings.filter((item) => item.city === row.city).length;
                        return { value: row.city, label: row.city_label || row.city, count };
                    })
                    .sort((a, b) => a.label.localeCompare(b.label));
            },
            get areas() {
                return uniqueBy(this.filteredBy(1), (row) => row.area)
                    .map((row) => {
                        const count = this.filteredBy(1).filter((item) => item.area === row.area).length;
                        return { value: row.area, label: row.area, count };
                    })
                    .sort((a, b) => a.label.localeCompare(b.label));
            },
            get buildings() {
                return uniqueBy(this.filteredBy(2), (row) => String(row.property_id))
                    .map((row) => {
                        const count = this.filteredBy(2).filter((item) => String(item.property_id) === String(row.property_id)).length;
                        return { value: String(row.property_id), label: row.property_label || row.property, count };
                    })
                    .sort((a, b) => a.label.localeCompare(b.label));
            },
            get unitTypes() {
                return uniqueBy(this.filteredBy(3), (row) => row.unit_type)
                    .filter((row) => row.unit_type)
                    .map((row) => ({ value: row.unit_type, label: row.unit_type_label || row.unit_type }))
                    .sort((a, b) => a.label.localeCompare(b.label));
            },
            get layouts() {
                return uniqueBy(this.filteredBy(4), (row) => layoutKey(row.bedrooms))
                    .map((row) => {
                        const key = layoutKey(row.bedrooms);
                        return { value: key, label: layoutLabel(key) };
                    })
                    .sort((a, b) => String(a.value).localeCompare(String(b.value)));
            },
            get rentBands() {
                const rents = this.filteredBy(5).map((row) => Number(row.rent) || 0);
                if (!rents.length) return [];
                const lowest = Math.min(...rents);
                return rentBands
                    .filter((band) => lowest <= band)
                    .map((band) => ({ value: String(band), label: `Up to KES ${band.toLocaleString()}` }));
            },
            get remainingCount() {
                let rows = this.filteredBy(5);
                if (this.max_rent) {
                    const cap = Number(this.max_rent);
                    rows = rows.filter((row) => Number(row.rent) <= cap);
                }
                return rows.length;
            },
            get needsArea() {
                return this.city !== '' && this.areas.length > 1;
            },
            get needsBuilding() {
                return this.city !== '' && this.buildings.length > 1;
            },
            get cityIsBroad() {
                return this.listings.some((row) => row.city === this.city && row.broad_city);
            },
            get canSearch() {
                if (!this.city) return false;
                if (this.needsArea && !this.area) return false;
                if (this.needsBuilding && !this.property_id) return false;
                return this.remainingCount > 0;
            },
            onCity() {
                this.area = '';
                this.property_id = '';
                this.resetHome();
                if (this.areas.length === 1) {
                    this.area = this.areas[0].value;
                    this.onArea();
                }
            },
            onArea() {
                this.property_id = '';
                this.resetHome();
                if (this.buildings.length === 1) {
                    this.property_id = this.buildings[0].value;
                    this.onBuilding();
                }
            },
            onBuilding() {
                this.resetHome();
            },
            resetHome() {
                this.unit_type = '';
                this.bedrooms = 'any';
                this.max_rent = '';
            },
        };
    });

    Alpine.data('listingShareSave', (url = '', text = '') => ({
        copied: false,
        async shareListing() {
            const payload = { title: document.title, text, url };
            try {
                if (navigator.share) {
                    await navigator.share(payload);
                    return;
                }
            } catch (error) {
                if (error?.name === 'AbortError') {
                    return;
                }
            }
            try {
                await navigator.clipboard.writeText(url || window.location.href);
                this.copied = true;
                setTimeout(() => { this.copied = false; }, 2000);
            } catch {
                window.prompt('Copy this listing link', url || window.location.href);
            }
        },
    }));
});

if (!window.Alpine?.started) {
    window.Alpine = Alpine;
    Alpine.start();
}

/** Scroll reveals and decorative motion, reinitialized after Turbo navigation. */
const observeFadeIns = () => {
    const root = document.documentElement;
    const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches ?? false;
    window.__publicRevealObserver?.disconnect();
    window.__publicRevealObserver = null;
    root.classList.toggle('public-reduced-motion', reducedMotion);
    root.classList.add('public-motion-ready');

    const surfaces = document.querySelectorAll(
        '#public-main .hero, #public-main .capabilities, #public-main .pricing-band, #public-main .wide-cta, #public-main .privacy-hero, #public-main .public-content-hero, #public-main .legal-wrap'
    );
    surfaces.forEach((surface) => {
        surface.classList.add('has-motion-orbs');
        if (surface.querySelector('.public-motion-orb')) return;
        ['blue', 'coral'].forEach((tone, index) => {
            const orb = document.createElement('span');
            orb.className = `public-motion-orb public-motion-orb-${tone}`;
            orb.setAttribute('aria-hidden', 'true');
            orb.style.setProperty('--orb-index', String(index));
            surface.prepend(orb);
        });
    });

    document.querySelectorAll(
        '#public-main > section:not(.hero), #public-main .card, #public-main .plan-card, #public-main .form-card, #public-main .legal-nav, #public-main .legal-content, #public-main .legal-section, #public-main .privacy-callout, #public-main .privacy-info-card, #public-main .signup-section, #public-main .summary-card, #public-main .checkout-card'
    ).forEach((node) => {
        if (!node.classList.contains('reveal')) node.classList.add('public-animate-in');
    });

    const nodes = document.querySelectorAll('#public-main .reveal, #public-main .public-animate-in');
    if (!nodes.length) return;
    if (reducedMotion || !('IntersectionObserver' in window)) {
        nodes.forEach((node) => node.classList.add('is-visible'));
        return;
    }

    window.__publicRevealObserver?.disconnect();
    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        },
        { rootMargin: '0px 0px -7% 0px', threshold: 0.12 }
    );

    nodes.forEach((el) => {
        const siblingReveals = [...(el.parentElement?.querySelectorAll('.reveal, .public-animate-in') ?? [])];
        const stagger = siblingReveals.indexOf(el);
        el.style.setProperty('--reveal-delay', `${Math.min(Math.max(stagger, 0), 5) * 90}ms`);
        if (!el.classList.contains('is-visible')) observer.observe(el);
    });
    window.__publicRevealObserver = observer;
};

document.addEventListener('turbo:load', observeFadeIns);
document.addEventListener('turbo:frame-load', observeFadeIns);
document.addEventListener('DOMContentLoaded', observeFadeIns, { once: true });
if (document.readyState !== 'loading') observeFadeIns();
