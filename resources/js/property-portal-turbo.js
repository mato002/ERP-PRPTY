import * as Turbo from '@hotwired/turbo';
import { isPropertyFormModalLink } from './property-form-modal';
import { closeAllPropertyDropdowns } from './property-dropdown-cleanup';
import { recoverPropertyScrollState } from './property-modal-manager';
import { wireAutoFilterForms } from './property-auto-filter';
import { resetPropertyFlashDedupe, schedulePropertyFlash } from './property-flash-lifecycle';
import {
    notePendingWorkspaceNavigation,
    reconcilePropertyFrameWithBrowserUrl as runPropertyFrameReconciliation,
    resetPropertyFrameReconcileToken,
    scheduleDeferredPropertyFrameReconciliation,
    stampPropertyMainFrameLoaded,
} from './property-frame-reconciliation';
import {
    bumpPropertyHydrationGeneration,
    PROPERTY_MAIN_FRAME_ID,
    resetPropertyHydrationGuard,
    schedulePropertyWorkspaceHydration,
} from './property-workspace-hydration';

/** Guard flag so frame redirects do not recurse through turbo:before-visit. */
let routingViaMainFrame = false;

/** Avoid reload loops when the shell is already being restored. */
let propertyPortalShellRecoveryInFlight = false;

/** Delay before dimming the frame — keep high so fast Turbo swaps feel instant. */
const FRAME_LOADING_DELAY_MS = 600;
const WORKSPACE_LOADING_FAILSAFE_MS = 30_000;
const WORKSPACE_LOADING_DELAY_MS = 120;
let frameLoadingTimer = null;
let workspaceLoadingFailsafeTimer = null;
let workspaceLoadingTimer = null;
let workspaceLoadingResizeObserver = null;
let workspaceLoadingResizeHandler = null;

function isBypassTurboUrl(url) {
    const path = url.pathname.toLowerCase();
    const params = url.searchParams;

    if (params.has('export') || params.has('download') || params.has('print')) {
        return true;
    }

    const format = (params.get('format') || '').toLowerCase();
    if (['csv', 'xls', 'xlsx', 'pdf', 'word', 'doc'].includes(format)) {
        return true;
    }

    if (path.includes('/export') || path.includes('/print') || path.includes('/download')) {
        return true;
    }

    return /\.(csv|xls|xlsx|pdf|doc|docx)$/i.test(path);
}

function isBypassTurboLink(element) {
    if (!(element instanceof HTMLAnchorElement)) {
        return false;
    }

    if (element.dataset.turbo === 'false') {
        return true;
    }

    if (element.hasAttribute('download') || element.target === '_blank') {
        return true;
    }

    const href = element.getAttribute('href');
    if (! href || href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:')) {
        return false;
    }

    try {
        return isBypassTurboUrl(new URL(href, window.location.href));
    } catch {
        return false;
    }
}

function wirePropertyBypassLinks(root = document) {
    const scope = root instanceof Document ? root : root;

    scope.querySelectorAll('a[href]').forEach((link) => {
        if (!(link instanceof HTMLAnchorElement) || ! isBypassTurboLink(link)) {
            return;
        }

        link.setAttribute('data-turbo', 'false');
        link.removeAttribute('data-turbo-frame');
    });
}

function showPropertyFrameSkeleton(frame) {
    if (!(frame instanceof HTMLElement) || frame.id !== PROPERTY_MAIN_FRAME_ID) {
        return;
    }

    hidePropertyFrameSkeleton(frame);

    const template = document.getElementById('property-frame-skeleton-template');
    const skeleton = template?.content?.firstElementChild?.cloneNode(true);
    if (skeleton instanceof HTMLElement) {
        frame.appendChild(skeleton);
    }
}

function hidePropertyFrameSkeleton(frame) {
    if (!(frame instanceof HTMLElement)) {
        return;
    }

    frame.querySelector('[data-property-frame-skeleton]')?.remove();
}

function getPropertyMainFrame() {
    const frame = document.getElementById(PROPERTY_MAIN_FRAME_ID);
    return frame instanceof HTMLElement ? frame : null;
}

function getWorkspaceLoadingEl() {
    return document.getElementById('property-workspace-loading');
}

function getGlobalProgressEl() {
    return document.getElementById('property-global-nav-progress');
}

function getWorkspaceErrorEl() {
    return document.getElementById('property-workspace-error');
}

function clearPropertyFrameLoading() {
    window.clearTimeout(frameLoadingTimer);
    frameLoadingTimer = null;
    const frame = getPropertyMainFrame();
    frame?.removeAttribute('data-property-loading');
    if (frame) {
        hidePropertyFrameSkeleton(frame);
    }
}

function schedulePropertyFrameLoading(frame) {
    if (!frame || frame.id !== PROPERTY_MAIN_FRAME_ID) {
        return;
    }
    window.clearTimeout(frameLoadingTimer);
    frame.removeAttribute('data-property-loading');
    frameLoadingTimer = window.setTimeout(() => {
        frame.setAttribute('data-property-loading', '');
    }, FRAME_LOADING_DELAY_MS);
}

function showWorkspaceLoading() {
    window.clearTimeout(workspaceLoadingTimer);
    workspaceLoadingTimer = window.setTimeout(() => {
        workspaceLoadingTimer = null;
        activateWorkspaceLoading();
    }, WORKSPACE_LOADING_DELAY_MS);
}

function activateWorkspaceLoading() {
    const loadingEl = getWorkspaceLoadingEl();
    const main = document.getElementById('property-workspace-main');
    if (loadingEl && main) {
        if (workspaceLoadingResizeHandler) {
            window.removeEventListener('resize', workspaceLoadingResizeHandler);
            workspaceLoadingResizeHandler = null;
        }
        workspaceLoadingResizeObserver?.disconnect();
        const syncOverlayBounds = () => {
            const rect = main.getBoundingClientRect();
            loadingEl.style.top = `${Math.max(0, rect.top)}px`;
            loadingEl.style.left = `${Math.max(0, rect.left)}px`;
            loadingEl.style.width = `${Math.max(0, Math.min(rect.width, window.innerWidth - Math.max(0, rect.left)))}px`;
            loadingEl.style.height = `${Math.max(0, Math.min(rect.height, window.innerHeight - Math.max(0, rect.top)))}px`;
        };
        syncOverlayBounds();
        main.setAttribute('data-workspace-loading-active', '');
        if ('ResizeObserver' in window) {
            workspaceLoadingResizeObserver = new ResizeObserver(syncOverlayBounds);
            workspaceLoadingResizeObserver.observe(main);
        }
        workspaceLoadingResizeHandler = syncOverlayBounds;
        window.addEventListener('resize', syncOverlayBounds, { passive: true });
    }
    loadingEl?.setAttribute('data-active', '');
    loadingEl?.setAttribute('aria-hidden', 'false');
    getGlobalProgressEl()?.setAttribute('data-active', '');
    window.clearTimeout(workspaceLoadingFailsafeTimer);
    workspaceLoadingFailsafeTimer = window.setTimeout(() => {
        showWorkspaceError(
            'This page is taking longer than expected. Check your connection and try again.',
            window.location.href,
        );
    }, WORKSPACE_LOADING_FAILSAFE_MS);
}

function hideWorkspaceLoading() {
    window.clearTimeout(workspaceLoadingTimer);
    workspaceLoadingTimer = null;
    window.clearTimeout(workspaceLoadingFailsafeTimer);
    workspaceLoadingFailsafeTimer = null;
    const loadingEl = getWorkspaceLoadingEl();
    const main = document.getElementById('property-workspace-main');
    if (workspaceLoadingResizeHandler) {
        window.removeEventListener('resize', workspaceLoadingResizeHandler);
        workspaceLoadingResizeHandler = null;
    }
    workspaceLoadingResizeObserver?.disconnect();
    workspaceLoadingResizeObserver = null;
    main?.removeAttribute('data-workspace-loading-active');
    loadingEl?.removeAttribute('data-active');
    loadingEl?.setAttribute('aria-hidden', 'true');
    getGlobalProgressEl()?.removeAttribute('data-active');
}

function hideWorkspaceError() {
    const el = getWorkspaceErrorEl();
    const main = document.getElementById('property-workspace-main');
    main?.removeAttribute('data-workspace-error-active');
    if (!el) {
        return;
    }
    el.removeAttribute('data-active');
    el.innerHTML = '';
}

function isIgnorableFrameFetchError(detail) {
    const error = detail?.error;
    if (error?.name === 'AbortError') {
        return true;
    }
    const message = String(error?.message || '').toLowerCase();
    if (message.includes('abort') || message.includes('cancel')) {
        return true;
    }

    return false;
}

function showWorkspaceError(message, retryUrl = null) {
    hideWorkspaceLoading();
    clearPropertyFrameLoading();
    const el = getWorkspaceErrorEl();
    const main = document.getElementById('property-workspace-main');
    if (!el) {
        return;
    }
    const safeMessage = message || 'This page could not be loaded.';
    el.innerHTML = `
        <div class="pointer-events-auto rounded-2xl border border-rose-200 bg-white p-5 shadow-lg max-w-lg w-full">
            <p class="text-sm font-semibold text-rose-800">Could not load workspace</p>
            <p class="mt-1 text-sm text-slate-600">${safeMessage}</p>
            ${retryUrl ? `<button type="button" class="mt-4 inline-flex items-center rounded-lg bg-emerald-600 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-700" data-property-retry-url="${retryUrl}">Try again</button>` : ''}
        </div>
    `;
    el.setAttribute('data-active', '');
    main?.setAttribute('data-workspace-error-active', '');
    el.querySelector('[data-property-retry-url]')?.addEventListener('click', () => {
        hideWorkspaceError();
        visitPropertyMainFrame(retryUrl);
    }, { once: true });
}

function routeNameMatches(current, pattern) {
    if (!current || !pattern) {
        return false;
    }
    if (pattern.endsWith('.*')) {
        const prefix = pattern.slice(0, -2);

        return current === prefix || current.startsWith(`${prefix}.`);
    }

    return current === pattern;
}

function syncPropertyHeaderTitle(title) {
    const headerTitle = document.querySelector('.property-topbar [data-property-header-title]');
    if (!(headerTitle instanceof HTMLElement)) {
        return;
    }
    const next = String(title || '').trim();
    if (next === '') {
        headerTitle.classList.add('hidden');
        headerTitle.textContent = '';
        return;
    }
    headerTitle.textContent = next;
    headerTitle.classList.remove('hidden');
}

function syncPropertyPortalNav(frame) {
    const routeEl = frame?.querySelector?.('#property-main-route');
    const routeName = routeEl?.dataset?.routeName ?? '';
    const pageTitle = routeEl?.dataset?.pageTitle ?? '';

    syncPropertyHeaderTitle(pageTitle);

    document.querySelectorAll('a[data-property-nav]').forEach((a) => {
        // Workspace tabs use server-side tabIsActive (route + query); JS pattern match would double-highlight (e.g. Leases + Expiry).
        if (a.classList.contains('property-workspace-tab') || a.classList.contains('property-workspace-subtab')) {
            return;
        }

        const raw = a.getAttribute('data-property-nav') || '';
        const patterns = raw.split('|').map((s) => s.trim()).filter(Boolean);
        const active = Boolean(routeName && patterns.some((p) => routeNameMatches(routeName, p)));
        if (active) {
            a.setAttribute('aria-current', 'page');
        } else {
            a.removeAttribute('aria-current');
        }
    });

    document.querySelectorAll('[data-property-nav-aggregate]').forEach((el) => {
        const raw = el.getAttribute('data-property-nav-aggregate') || '';
        const patterns = raw.split('|').map((s) => s.trim()).filter(Boolean);
        const active = Boolean(routeName && patterns.some((p) => routeNameMatches(routeName, p)));
        if (active) {
            el.setAttribute('data-section-active', '');
        } else {
            el.removeAttribute('data-section-active');
        }
    });

    const workspaceLabel = document.querySelector('.property-topbar [data-property-header-workspace]');
    const activeWorkspaceLink = document.querySelector('.property-sidebar a[data-workspace-label][aria-current="page"]');
    if (workspaceLabel instanceof HTMLElement) {
        const label = activeWorkspaceLink instanceof HTMLElement
            ? (activeWorkspaceLink.dataset.workspaceLabel || '')
            : '';
        workspaceLabel.textContent = label;
        workspaceLabel.classList.toggle('hidden', label === '');
    }
}

function scrollPropertyMainToTop(frame) {
    if (frame?.id !== PROPERTY_MAIN_FRAME_ID) {
        return;
    }
    const main = frame.closest('main');
    if (main) {
        main.scrollTop = 0;
    }
}

function isPropertyPortalGuestUrl(url) {
    const path = url.pathname.replace(/\/+$/, '').toLowerCase();

    return /\/property\/(tenant|landlord)\/login$/i.test(path);
}

function isPropertyPortalGuestPage(url = window.location.href) {
    if (document.documentElement?.getAttribute('data-pwa-context') === 'portal-guest') {
        return true;
    }

    try {
        return isPropertyPortalGuestUrl(new URL(url, window.location.href));
    } catch {
        return false;
    }
}

function isPropertyShellUrl(url) {
    if (url.origin !== window.location.origin) {
        return false;
    }

    if (isPropertyPortalGuestUrl(url)) {
        return false;
    }

    const path = url.pathname;

    // /profile is shared by agent/property users and platform administrators.
    // Super Admin renders its own shell, so property-shell recovery must not
    // repeatedly navigate that page while looking for #property-main.
    const isSuperAdminShell = document.documentElement?.classList.contains('superadmin-document');

    return path.startsWith('/property/') || (path.startsWith('/profile') && !isSuperAdminShell);
}

/** Full portal layout (head assets + sidebar/header + #property-main) must be present. */
function hasPropertyPortalShell() {
    return document.documentElement?.getAttribute('data-pwa-context') === 'portal'
        && document.getElementById('property-shell-header') instanceof HTMLElement
        && document.getElementById(PROPERTY_MAIN_FRAME_ID) instanceof HTMLElement;
}

/** Tailwind is bundled in app.css — when it drops, sidebar stays width:0 and the page looks "unstyled". */
function isPortalStylesheetActive() {
    const probe = document.createElement('div');
    probe.className = 'hidden';
    probe.style.position = 'absolute';
    probe.style.pointerEvents = 'none';
    document.documentElement.appendChild(probe);
    const active = window.getComputedStyle(probe).display === 'none';
    probe.remove();

    return active;
}

/** Print header must stay hidden on screen; visible chrome means layout CSS dropped. */
function isPropertyPrintChromeVisibleOnScreen() {
    if (window.matchMedia('print').matches) {
        return false;
    }

    const el = document.querySelector('.property-print-only');
    if (!(el instanceof HTMLElement)) {
        return false;
    }

    const style = window.getComputedStyle(el);

    return style.display !== 'none' && style.visibility !== 'hidden';
}

function isBuiltAppStylesheetLoaded() {
    const links = Array.from(document.querySelectorAll('link[rel="stylesheet"]')).filter((link) => {
        if (!(link instanceof HTMLLinkElement)) {
            return false;
        }

        return /\/build\/assets\/app-[^/?#]+\.css(?:[?#]|$)/i.test(link.href);
    });

    if (links.length === 0) {
        return true;
    }

    return links.every((link) => {
        if (link.disabled) {
            return false;
        }

        try {
            return link.sheet instanceof CSSStyleSheet;
        } catch {
            return false;
        }
    });
}

function isPortalPresentationHealthy() {
    if (!isPortalStylesheetActive()) {
        return false;
    }

    if (isPropertyPrintChromeVisibleOnScreen()) {
        return false;
    }

    if (document.readyState === 'complete' && !isBuiltAppStylesheetLoaded()) {
        return false;
    }

    return true;
}

function recoverPropertyPortalDocument(url = window.location.href) {
    if (propertyPortalShellRecoveryInFlight) {
        return;
    }
    propertyPortalShellRecoveryInFlight = true;
    window.location.assign(url);
}

function ensurePropertyPortalShell(url = window.location.href) {
    if (isPropertyPortalGuestPage(url)) {
        return true;
    }

    if (!isPropertyShellUrl(new URL(url, window.location.href))) {
        return true;
    }
    if (!hasPropertyPortalShell() || !isPortalPresentationHealthy()) {
        recoverPropertyPortalDocument(url);

        return false;
    }

    return true;
}

function isPortalAuthFailureResponse(status, responseUrl) {
    if (status === 401 || status === 403 || status === 419) {
        return true;
    }

    if (!responseUrl) {
        return false;
    }

    // Staff login lives outside the property shell — let the browser handle redirects/errors.
    if (document.documentElement?.dataset.turbo === 'false') {
        return false;
    }

    try {
        const path = new URL(responseUrl, window.location.href).pathname.replace(/\/+$/, '');

        return path === '/login' || path.endsWith('/login');
    } catch {
        return false;
    }
}

const PORTAL_SHELL_WATCH_MS = 90_000;
let portalShellWatchTimer = null;
let portalStylesheetRecoveryBound = false;

function bindPortalStylesheetRecovery() {
    if (portalStylesheetRecoveryBound) {
        return;
    }
    portalStylesheetRecoveryBound = true;

    document.querySelectorAll('link[rel="stylesheet"]').forEach((link) => {
        if (!(link instanceof HTMLLinkElement)) {
            return;
        }

        if (!/\/build\/assets\/app-[^/?#]+\.css(?:[?#]|$)/i.test(link.href)) {
            return;
        }

        link.addEventListener('error', () => {
            if (isPropertyPortalGuestPage()) {
                return;
            }

            if (!isPropertyShellUrl(new URL(window.location.href, window.location.href))) {
                return;
            }

            recoverPropertyPortalDocument(window.location.href);
        });
    });
}

function startPortalShellWatch() {
    if (document.documentElement?.getAttribute('data-pwa-context') !== 'portal') {
        return;
    }

    if (isPropertyPortalGuestPage()) {
        return;
    }

    if (portalShellWatchTimer !== null) {
        return;
    }

    portalShellWatchTimer = window.setInterval(() => {
        if (document.visibilityState !== 'visible') {
            return;
        }

        try {
            if (isPropertyShellUrl(new URL(window.location.href, window.location.href))) {
                ensurePropertyPortalShell();
            }
        } catch {
            // ignore malformed URLs
        }
    }, PORTAL_SHELL_WATCH_MS);
}

function bootPropertyPortalShellGuards() {
    if (isPropertyPortalGuestPage()) {
        return;
    }

    bindPortalStylesheetRecovery();
    startPortalShellWatch();

    try {
        if (isPropertyShellUrl(new URL(window.location.href, window.location.href))) {
            ensurePropertyPortalShell();
        }
    } catch {
        // ignore malformed URLs
    }
}

/** Hub shell paths redirect server-side — Turbo frame visits need the concrete tab URL. */
function resolvePropertyNavUrl(href) {
    try {
        const url = new URL(href, window.location.href);
        const path = url.pathname.replace(/\/+$/, '');

        if (path.endsWith('/property/listings')) {
            url.pathname = `${path}/create`;

            return url.toString();
        }
    } catch {
        // ignore malformed URLs
    }

    return href;
}

function shouldUseMainFrame(element) {
    if (!(element instanceof HTMLElement)) {
        return false;
    }
    if (element.dataset.turbo === 'false') {
        return false;
    }
    const frameTarget = element.getAttribute('data-turbo-frame');
    if (frameTarget === '_top') {
        return false;
    }

    return true;
}

/**
 * Navigate only the #property-main frame — sidebar/header/footer stay mounted.
 */
function visitPropertyMainFrame(url) {
    if (!ensurePropertyPortalShell(url)) {
        return;
    }

    routingViaMainFrame = true;
    hideWorkspaceError();
    try {
        let forceFresh = false;
        try {
            const parsed = new URL(url, window.location.href);
            forceFresh = parsed.searchParams.has('selected_unit');
        } catch {
            // ignore malformed URLs
        }

        Turbo.visit(resolvePropertyNavUrl(url), {
            frame: PROPERTY_MAIN_FRAME_ID,
            action: 'advance',
            ...(forceFresh ? { shouldCacheSnapshot: () => false } : {}),
        });
    } finally {
        routingViaMainFrame = false;
    }
}

/** Shared helper for inline scripts (workspace row clicks, export menus, etc.). */
function visitPropertyUrl(href) {
    if (!href) {
        return;
    }
    try {
        const url = new URL(href, window.location.href);
        if (!isPropertyShellUrl(url)) {
            window.location.href = href;
            return;
        }
        visitPropertyMainFrame(url.toString());
    } catch {
        window.location.href = href;
    }
}

window.visitPropertyMain = visitPropertyUrl;

function wirePropertyFrameNavigation(root = document) {
    if (!(root instanceof Document || root instanceof Element)) {
        return;
    }

    const scope = root instanceof Document ? root : root;

    wirePropertyBypassLinks(scope);

    scope.querySelectorAll('a[href]:not([data-property-nav-wired])').forEach((link) => {
        if (!(link instanceof HTMLAnchorElement)) {
            return;
        }
        if (isBypassTurboLink(link) || ! shouldUseMainFrame(link) || link.target === '_blank' || link.hasAttribute('download')) {
            return;
        }
        if (link.hasAttribute('data-turbo-frame')) {
            link.setAttribute('data-property-nav-wired', '1');
            return;
        }
        const href = link.getAttribute('href');
        if (!href || href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:') || href.startsWith('javascript:')) {
            return;
        }
        try {
            if (!isPropertyShellUrl(new URL(href, window.location.href))) {
                return;
            }
        } catch {
            return;
        }
        link.setAttribute('data-turbo-frame', PROPERTY_MAIN_FRAME_ID);
        link.setAttribute('data-property-nav-wired', '1');
    });

    scope.querySelectorAll('form[action]:not([data-property-nav-wired])').forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        if (!shouldUseMainFrame(form) || form.target === '_blank') {
            return;
        }
        if (form.hasAttribute('data-turbo-frame')) {
            form.setAttribute('data-property-nav-wired', '1');
            return;
        }
        try {
            if (!isPropertyShellUrl(new URL(form.action || window.location.href, window.location.href))) {
                return;
            }
        } catch {
            return;
        }
        form.setAttribute('data-turbo-frame', PROPERTY_MAIN_FRAME_ID);
        form.setAttribute('data-property-nav-wired', '1');
    });
}

function ensurePropertyFormUsesMainFrame(form) {
    if (!(form instanceof HTMLFormElement)) {
        return;
    }
    if (!shouldUseMainFrame(form) || form.target === '_blank') {
        return;
    }
    if (form.hasAttribute('data-turbo-frame')) {
        return;
    }
    try {
        if (!isPropertyShellUrl(new URL(form.action || window.location.href, window.location.href))) {
            return;
        }
    } catch {
        return;
    }
    form.setAttribute('data-turbo-frame', PROPERTY_MAIN_FRAME_ID);
}

/** Re-fetch #property-main when browser URL and frame route metadata disagree (Phase 2B). */
function reconcilePropertyFrameWithBrowserUrl(frame, options = {}) {
    runPropertyFrameReconciliation(frame, visitPropertyMainFrame, options);
}

const workspaceHydrationHooks = {
    clearPropertyFrameLoading,
    hideWorkspaceLoading,
    hideWorkspaceError,
    clearAllStuckPropertySubmitButtons,
    syncPropertyPortalNav,
    reconcilePropertyFrameWithBrowserUrl,
    schedulePropertyFrameReconciliation: (frame, options = {}) => {
        scheduleDeferredPropertyFrameReconciliation(frame, visitPropertyMainFrame, options);
    },
    scrollPropertyMainToTop,
    wirePropertyFrameNavigation,
    onHydrationComplete: (frame) => {
        wireAutoFilterForms(frame);
        if (frame instanceof HTMLElement && frame.querySelector('[data-swal-flash]')) {
            schedulePropertyFlash(frame, 'hydration:complete', { force: true });
        }
    },
};

function afterMainFrameSwap(frame, source) {
    schedulePropertyWorkspaceHydration(frame, source, workspaceHydrationHooks);
}

document.addEventListener('turbo:before-fetch-request', (event) => {
    // Turbo 8 hover-prefetch also fires this event. Closing menus here makes the
    // Actions popup vanish as soon as the pointer reaches a link.
    const headers = event.detail?.fetchOptions?.headers || {};
    const purpose = String(
        headers['Sec-Purpose']
        || headers['Purpose']
        || headers['X-Sec-Purpose']
        || headers['sec-purpose']
        || '',
    ).toLowerCase();
    if (purpose.includes('prefetch') || event.detail?.prefetch === true) {
        return;
    }

    closeAllPropertyDropdowns();
});

document.addEventListener('turbo:frame-request-started', (event) => {
    const frame = event.target;
    if (frame instanceof HTMLElement) {
        schedulePropertyFrameLoading(frame);
        if (frame.id === PROPERTY_MAIN_FRAME_ID) {
            showWorkspaceLoading();
        }
    }
});

document.addEventListener('turbo:frame-request-finished', (event) => {
    const frame = event.target;
    if (frame instanceof HTMLElement && frame.id === PROPERTY_MAIN_FRAME_ID) {
        clearPropertyFrameLoading();
        // A finished request is terminal even when Turbo cannot render a frame
        // (for example, a server error or an unexpected response). Do not leave
        // the global progress bar active waiting for turbo:frame-render.
        hideWorkspaceLoading();
        const fetchResponse = event.detail?.fetchResponse;
        const status = fetchResponse?.response?.status;
        if (!fetchResponse || (typeof status === 'number' && status >= 200 && status < 400)) {
            hideWorkspaceError();
        }
    }
});

document.addEventListener('turbo:before-frame-render', (event) => {
    if (!(event.target instanceof HTMLElement) || event.target.id !== PROPERTY_MAIN_FRAME_ID) {
        return;
    }
    hideWorkspaceError();
    clearPropertyFrameLoading();
    bumpPropertyHydrationGeneration(event.target);
});

document.addEventListener('turbo:frame-render', (event) => {
    if (!(event.target instanceof HTMLElement) || event.target.id !== PROPERTY_MAIN_FRAME_ID) {
        return;
    }
    stampPropertyMainFrameLoaded();
    hideWorkspaceLoading();
    clearPropertyFrameLoading();
});

function markPropertyFormSubmitting(form) {
    const btn = form.querySelector('button[type="submit"]');
    if (!(btn instanceof HTMLButtonElement) || btn.dataset.propertySubmitting === '1') {
        return;
    }
    btn.dataset.propertySubmitting = '1';
    btn.dataset.propertySubmitDefaultLabel = btn.textContent?.trim() || 'Save';
    btn.disabled = true;
    btn.textContent = 'Saving…';
}

function clearPropertyFormSubmitting(form) {
    if (!(form instanceof HTMLFormElement)) {
        return;
    }
    const btn = form.querySelector('button[type="submit"][data-property-submitting="1"]');
    if (!(btn instanceof HTMLButtonElement)) {
        return;
    }
    btn.disabled = false;
    btn.textContent = btn.dataset.propertySubmitDefaultLabel || 'Save';
    delete btn.dataset.propertySubmitting;
    delete btn.dataset.propertySubmitDefaultLabel;
}

function clearAllStuckPropertySubmitButtons() {
    document.querySelectorAll('button[type="submit"][data-property-submitting="1"]').forEach((btn) => {
        if (!(btn instanceof HTMLButtonElement)) {
            return;
        }
        const form = btn.closest('form');
        if (form instanceof HTMLFormElement) {
            clearPropertyFormSubmitting(form);
        }
    });
}

document.addEventListener('turbo:submit-start', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }
    ensurePropertyFormUsesMainFrame(form);
    if (form.closest(`#${PROPERTY_MAIN_FRAME_ID}`)) {
        showWorkspaceLoading();
        queueMicrotask(() => markPropertyFormSubmitting(form));
    }
});

document.addEventListener('turbo:submit-end', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    clearPropertyFormSubmitting(form);

    if (!form.closest(`#${PROPERTY_MAIN_FRAME_ID}`)) {
        return;
    }

    hideWorkspaceLoading();
    clearPropertyFrameLoading();
    recoverPropertyScrollState('turbo:submit-end');

    if (event.detail?.success) {
        resetPropertyFlashDedupe('turbo:submit-end');
    }
});

/**
 * The statement detail content is replaced by Turbo Frames, so its controls
 * need delegated handlers from this persistent app bundle (not page inline JS).
 */
function syncStatementBulkReversalSelection() {
    const form = document.getElementById('statement-bulk-reversal');
    const master = document.getElementById('statement-select-page');
    const button = document.getElementById('statement-bulk-reverse-button');
    const count = document.getElementById('statement-reversal-count');
    if (!(form instanceof HTMLFormElement) || !(master instanceof HTMLInputElement)
        || !(button instanceof HTMLButtonElement) || !(count instanceof HTMLElement)) {
        return;
    }

    const checkboxes = Array.from(document.querySelectorAll('[data-statement-reversal-checkbox]'));
    let selected = checkboxes.filter((checkbox) => checkbox.checked);
    if (selected.length > 100) {
        selected.slice(100).forEach((checkbox) => { checkbox.checked = false; });
        selected = selected.slice(0, 100);
    }

    form.querySelectorAll('[data-statement-bulk-payment-id]').forEach((input) => input.remove());
    selected.forEach((checkbox) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'payment_ids[]';
        input.value = checkbox.value;
        input.dataset.statementBulkPaymentId = '1';
        form.appendChild(input);
    });

    button.disabled = selected.length === 0;
    count.textContent = `${selected.length} selected`;
    checkboxes.forEach((checkbox) => { checkbox.disabled = !checkbox.checked && selected.length >= 100; });
    master.checked = checkboxes.length > 0 && selected.length === checkboxes.length;
    master.indeterminate = selected.length > 0 && selected.length < checkboxes.length;
}

document.addEventListener('change', (event) => {
    const target = event.target;
    if (!(target instanceof HTMLInputElement)) {
        return;
    }

    if (target.id === 'statement-select-page') {
        const checkboxes = Array.from(document.querySelectorAll('[data-statement-reversal-checkbox]'));
        checkboxes.forEach((checkbox, index) => { checkbox.checked = target.checked && index < 100; });
        syncStatementBulkReversalSelection();
        return;
    }

    if (target.matches('[data-statement-reversal-checkbox]')) {
        syncStatementBulkReversalSelection();
    }
});

document.addEventListener('turbo:frame-load', (event) => {
    if (event.target instanceof HTMLElement && event.target.id === PROPERTY_MAIN_FRAME_ID) {
        syncStatementBulkReversalSelection();
    }
});
document.addEventListener('turbo:load', syncStatementBulkReversalSelection);
document.addEventListener('DOMContentLoaded', syncStatementBulkReversalSelection);
syncStatementBulkReversalSelection();

const statementMonthDetailCache = new Map();

function setStatementMonthExpanded(frame, month, expanded) {
    frame.querySelectorAll('[data-property-statement-month-toggle]').forEach((control) => {
        if (control.dataset.month !== month) {
            return;
        }
        control.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        control.textContent = control.dataset.monthToggleRole === 'icon'
            ? (expanded ? '−' : '+')
            : (expanded ? 'Hide units' : 'Unit breakdown');
    });
}

document.addEventListener('click', async (event) => {
    const control = event.target instanceof Element
        ? event.target.closest('[data-property-statement-month-toggle]')
        : null;
    if (!(control instanceof HTMLAnchorElement)) {
        return;
    }

    const frame = control.closest(`#${PROPERTY_MAIN_FRAME_ID}`);
    const month = control.dataset.month || '';
    const summary = frame?.querySelector(`[data-statement-month-summary="${CSS.escape(month)}"]`);
    if (!(frame instanceof HTMLElement) || !(summary instanceof HTMLTableRowElement) || month === '') {
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();
    const cacheKey = control.dataset.monthDetailUrl || month;

    const current = frame.querySelector(`[data-statement-month-detail="${CSS.escape(month)}"]`);
    if (current instanceof HTMLTableRowElement) {
        statementMonthDetailCache.set(cacheKey, current.innerHTML);
        current.remove();
        setStatementMonthExpanded(frame, month, false);
        return;
    }

    frame.querySelectorAll('[data-statement-month-detail]').forEach((row) => {
        const openMonth = row.getAttribute('data-statement-month-detail') || '';
        const openControl = frame.querySelector(`[data-property-statement-month-toggle][data-month="${CSS.escape(openMonth)}"]`);
        statementMonthDetailCache.set(openControl?.dataset.monthDetailUrl || openMonth, row.innerHTML);
        row.remove();
        setStatementMonthExpanded(frame, openMonth, false);
    });

    setStatementMonthExpanded(frame, month, true);
    const detailRow = document.createElement('tr');
    detailRow.dataset.statementMonthDetail = month;
    detailRow.className = 'bg-slate-50/80';
    detailRow.innerHTML = '<td colspan="4" class="px-3 py-4"><p class="text-sm text-slate-600">Loading this month’s unit detail…</p></td>';
    summary.insertAdjacentElement('afterend', detailRow);

    const cachedHtml = statementMonthDetailCache.get(cacheKey);
    if (cachedHtml) {
        detailRow.innerHTML = cachedHtml;
        return;
    }

    const detailUrl = control.dataset.monthDetailUrl;
    if (!detailUrl) {
        detailRow.innerHTML = '<td colspan="4" class="px-3 py-4"><p class="text-sm text-rose-700">Unable to load this month’s details.</p></td>';
        return;
    }

    try {
        const response = await fetch(detailUrl, {
            credentials: 'same-origin',
            headers: { Accept: 'text/html' },
        });
        if (!response.ok) {
            throw new Error(`Request failed (${response.status})`);
        }
        const html = await response.text();
        // A standalone <tr> is invalid in a document context and some browsers
        // discard it during parsing. Give the returned row its table context
        // before locating the month fragment.
        const parsed = new DOMParser().parseFromString(`<table><tbody>${html}</tbody></table>`, 'text/html');
        const fragment = parsed.querySelector(`[data-property-statement-month-fragment="${CSS.escape(month)}"]`);
        if (!(fragment instanceof HTMLTableRowElement)) {
            throw new Error('The month detail response was incomplete.');
        }

        statementMonthDetailCache.set(cacheKey, fragment.innerHTML);
        if (detailRow.isConnected) {
            detailRow.innerHTML = fragment.innerHTML;
        }
    } catch {
        if (detailRow.isConnected) {
            detailRow.innerHTML = '<td colspan="4" class="px-3 py-4"><p class="text-sm text-rose-700">Could not load this month. Click “Unit breakdown” to try again.</p></td>';
        }
    }
}, true);

/**
 * Keep every in-shell property navigation inside the persistent main frame.
 * This capture-phase guard also covers links added by older/legacy workspace
 * pages before Turbo's Drive handler can replace the whole document.
 */
document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
    }

    const target = event.target;
    const link = target instanceof Element ? target.closest('a[href]') : null;
    if (!(link instanceof HTMLAnchorElement)
        || isBypassTurboLink(link)
        || ! shouldUseMainFrame(link)
        || link.target === '_blank'
        || link.hasAttribute('download')
        || isPropertyFormModalLink(link)) {
        return;
    }

    const frameTarget = link.getAttribute('data-turbo-frame');
    if (frameTarget && frameTarget !== PROPERTY_MAIN_FRAME_ID) {
        return;
    }

    const href = link.getAttribute('href') || '';
    if (href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:') || href.startsWith('javascript:')) {
        return;
    }

    let url;
    try {
        url = new URL(link.href, window.location.href);
    } catch {
        return;
    }
    if (!isPropertyShellUrl(url)) {
        return;
    }

    if (link.classList.contains('property-workspace-tab') || link.classList.contains('property-workspace-subtab')) {
        notePendingWorkspaceNavigation(url.toString());
    }
    event.preventDefault();
    closeAllPropertyDropdowns();
    showWorkspaceLoading();
    visitPropertyMainFrame(resolvePropertyNavUrl(url.toString()));
}, true);

document.addEventListener('turbo:fetch-request-error', (event) => {
    const formSubmission = event.detail?.formSubmission;
    const form = formSubmission?.formElement;
    if (form instanceof HTMLFormElement) {
        clearPropertyFormSubmitting(form);
        if (window.Swal) {
            window.Swal.fire({
                icon: 'error',
                title: 'Could not save',
                text: 'The server did not respond. Check your connection and try again.',
                confirmButtonColor: '#dc2626',
            });
        }
    }

    const frame = event.target;
    if (frame instanceof HTMLElement && frame.id === PROPERTY_MAIN_FRAME_ID) {
        hideWorkspaceLoading();
        clearPropertyFrameLoading();
        if (isIgnorableFrameFetchError(event.detail)) {
            return;
        }
        showWorkspaceError('Network error while loading this page.', window.location.href);
    }
});

document.addEventListener('turbo:click', (event) => {
    if (window.PropertyModalManager?.getStack?.()?.length > 0) {
        const target = event.target;
        if (!(target instanceof Element) || !target.closest('[data-property-modal-panel]')) {
            event.preventDefault();
            event.stopPropagation();

            return;
        }
    }

    const link = event.target?.closest?.('a[href]');
    if (!(link instanceof HTMLAnchorElement)) {
        return;
    }
    if (isBypassTurboLink(link) || ! shouldUseMainFrame(link) || link.target === '_blank' || link.hasAttribute('download')) {
        return;
    }

    let url;
    try {
        url = new URL(link.href, window.location.href);
    } catch {
        return;
    }
    if (!isPropertyShellUrl(url)) {
        return;
    }

    if (isPropertyFormModalLink(link)) {
        return;
    }

    const frameTarget = link.getAttribute('data-turbo-frame');
    const usesNativeMainFrame = frameTarget === PROPERTY_MAIN_FRAME_ID;

    if (link.classList.contains('property-workspace-tab') || link.classList.contains('property-workspace-subtab')) {
        notePendingWorkspaceNavigation(url.toString());
    }

    closeAllPropertyDropdowns();
    showWorkspaceLoading();

    // Links already targeting #property-main: let Turbo handle the frame swap (faster, no double-fetch).
    if (usesNativeMainFrame) {
        return;
    }

    event.preventDefault();
    visitPropertyMainFrame(resolvePropertyNavUrl(url.toString()));
});

document.addEventListener('turbo:frame-missing', (event) => {
    const frame = event.target;
    if (!(frame instanceof HTMLElement) || frame.id !== PROPERTY_MAIN_FRAME_ID) {
        return;
    }

    event.preventDefault();
    const responseUrl = event.detail?.response?.url || window.location.href;
    if (!hasPropertyPortalShell()) {
        recoverPropertyPortalDocument(responseUrl);

        return;
    }

    // A full-page response without the requested frame usually means the
    // server redirected (for example, to an auth/error page) or returned an
    // exception page. Reload it as a document so the destination can render
    // its actual response instead of leaving the user on a blank workspace.
    recoverPropertyPortalDocument(responseUrl || window.location.href);
});

document.addEventListener('turbo:frame-load', (event) => {
    const frame = event.target;
    if (!(frame instanceof HTMLElement) || frame.id !== PROPERTY_MAIN_FRAME_ID) {
        return;
    }
    afterMainFrameSwap(frame, 'turbo:frame-load');
});

/**
 * Last-resort safety net: block Drive visits to in-portal URLs.
 */
document.addEventListener('turbo:before-visit', (event) => {
    if (routingViaMainFrame) {
        return;
    }

    let url;
    try {
        url = new URL(event.detail.url, window.location.href);
    } catch {
        return;
    }
    if (!isPropertyShellUrl(url)) {
        return;
    }

    event.preventDefault();
    visitPropertyMainFrame(event.detail.url);
});

document.addEventListener('turbo:load', () => {
    recoverPropertyScrollState('turbo:load');
    wirePropertyFrameNavigation();
    bootPropertyPortalShellGuards();
    const frame = document.getElementById(PROPERTY_MAIN_FRAME_ID);
    if (frame instanceof HTMLElement) {
        afterMainFrameSwap(frame, 'turbo:load');
    }
});

document.addEventListener('turbo:before-fetch-response', (event) => {
    const fetchResponse = event.detail?.fetchResponse;
    const status = fetchResponse?.response?.status;
    const responseUrl = fetchResponse?.response?.url || '';

    if (isPortalAuthFailureResponse(status, responseUrl)) {
        event.preventDefault();
        recoverPropertyPortalDocument(responseUrl || window.location.href);

        return;
    }

    if (status >= 500) {
        hideWorkspaceLoading();
        clearPropertyFrameLoading();
        const formSubmission = event.detail?.formSubmission;
        const form = formSubmission?.formElement;
        if (form instanceof HTMLFormElement) {
            clearPropertyFormSubmitting(form);
            if (window.Swal) {
                window.Swal.fire({
                    icon: 'error',
                    title: 'Could not save',
                    text: 'The server encountered an error. Please try again or contact support.',
                    confirmButtonColor: '#dc2626',
                });
            }
        }
    }
});

document.addEventListener('DOMContentLoaded', () => {
    recoverPropertyScrollState('dom:ready');
    wirePropertyFrameNavigation();
    bootPropertyPortalShellGuards();
    const frame = getPropertyMainFrame();
    if (frame) {
        afterMainFrameSwap(frame, 'dom:ready');
    }
});

window.addEventListener('popstate', () => {
    resetPropertyFlashDedupe('popstate');
    resetPropertyHydrationGuard('popstate');
    const frame = getPropertyMainFrame();
    if (frame) {
        resetPropertyFrameReconcileToken('popstate');
        let restoringOpenTask = false;
        try {
            restoringOpenTask = sessionStorage.getItem('ph.openTasks.restoreHistory') === '1';
            sessionStorage.removeItem('ph.openTasks.restoreHistory');
        } catch {
            // Continue normal reconciliation when session storage is unavailable.
        }
        if (!restoringOpenTask) {
            reconcilePropertyFrameWithBrowserUrl(frame, { force: true });
        }
    }
});

window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        resetPropertyHydrationGuard('pageshow:bfcache');
        resetPropertyFrameReconcileToken('pageshow:bfcache');
        resetPropertyFlashDedupe('pageshow:bfcache');
        recoverPropertyScrollState('pageshow:bfcache');

        if (!ensurePropertyPortalShell()) {
            return;
        }

        const frame = getPropertyMainFrame();
        if (frame) {
            reconcilePropertyFrameWithBrowserUrl(frame, { force: true });
            afterMainFrameSwap(frame, 'pageshow:bfcache');
        }
    }
});

document.addEventListener('visibilitychange', () => {
    if (document.visibilityState !== 'visible') {
        return;
    }

    recoverPropertyScrollState('visibility:visible');

    try {
        if (!isPropertyPortalGuestPage() && isPropertyShellUrl(new URL(window.location.href, window.location.href))) {
            ensurePropertyPortalShell();
        }
    } catch {
        // ignore malformed URLs
    }
});
