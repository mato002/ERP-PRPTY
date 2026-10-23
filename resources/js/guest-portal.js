import './swal-init';
import * as Turbo from '@hotwired/turbo';

import Alpine from 'alpinejs';

Turbo.start();

function targetGuestNavigation() {
    document.querySelectorAll('#auth-main a[href]').forEach((link) => {
        if (link.hasAttribute('data-turbo-frame') || link.target) return;
        let url;
        try { url = new URL(link.href, window.location.href); } catch { return; }
        if (url.origin !== window.location.origin) return;
        if (/\/(?:agent-signup|signup)\/?$/.test(url.pathname) || url.pathname === '/') {
            link.dataset.turboFrame = '_top';
        }
    });
}

document.addEventListener('turbo:load', targetGuestNavigation);
document.addEventListener('turbo:frame-load', targetGuestNavigation);
document.addEventListener('DOMContentLoaded', targetGuestNavigation, { once: true });

window.Alpine = Alpine;
Alpine.start();
