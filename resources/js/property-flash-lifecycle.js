/**
 * Phase 2D — single flash owner for the property portal (#property-main).
 * Coalesces __runSwalFlash after confirmed frame swaps; avoids duplicate scheduling.
 */

const PROPERTY_MAIN_FRAME_ID = 'property-main';
const FLASH_COALESCE_MS = 16;

let flashCoalesceTimer = null;
let lastPropertyFlashKey = null;

function isPropertyPortalShell() {
    return Boolean(
        document.getElementById(PROPERTY_MAIN_FRAME_ID) || document.body?.dataset?.propertyNavMode,
    );
}

function resolveFlashScope(scope) {
    if (scope instanceof HTMLElement && scope.id === PROPERTY_MAIN_FRAME_ID) {
        return scope;
    }
    if (scope instanceof Element) {
        const nested = scope.querySelector(`#${PROPERTY_MAIN_FRAME_ID}`);
        if (nested instanceof HTMLElement) {
            return nested;
        }
    }

    const frame = document.getElementById(PROPERTY_MAIN_FRAME_ID);

    return frame instanceof HTMLElement ? frame : document;
}

function propertyFlashDedupeKey(scope) {
    const frame = resolveFlashScope(scope);
    const route = frame.querySelector('#property-main-route')?.dataset?.routeName ?? '';
    const gen = frame.getAttribute('data-property-hydration-gen') ?? '';

    return `${window.location.pathname}${window.location.search}|${route}|${gen}`;
}

/**
 * Schedule flash drain once per frame generation / navigation (property portal only).
 *
 * @param {Document|Element} scope
 * @param {string} source
 * @param {{ force?: boolean }} [options]
 */
export function schedulePropertyFlash(scope, source = 'unknown', options = {}) {
    if (!isPropertyPortalShell() || typeof window.__runSwalFlash !== 'function') {
        return;
    }

    const { force = false } = options;
    const scopeEl = resolveFlashScope(scope);

    window.clearTimeout(flashCoalesceTimer);
    flashCoalesceTimer = window.setTimeout(() => {
        flashCoalesceTimer = null;

        if (window.__propertyWorkspaceHydrating === true) {
            schedulePropertyFlash(scopeEl, source, options);

            return;
        }

        const key = propertyFlashDedupeKey(scopeEl);
        if (!force && key === lastPropertyFlashKey) {
            return;
        }

        lastPropertyFlashKey = key;
        window.__runSwalFlash(scopeEl);
    }, FLASH_COALESCE_MS);
}

export function resetPropertyFlashDedupe(reason = 'manual') {
    lastPropertyFlashKey = null;
    window.clearTimeout(flashCoalesceTimer);
    flashCoalesceTimer = null;
    if (window.__PROPERTY_DEBUG_NAV === true) {
        console.debug('[PropertyFlash]', { action: 'reset-dedupe', reason });
    }
}

function formSubmitsIntoPropertyMain(form) {
    if (!(form instanceof HTMLFormElement)) {
        return false;
    }
    if (form.closest(`#${PROPERTY_MAIN_FRAME_ID}`)) {
        return true;
    }

    // Add-tenant and similar dialogs teleport the form onto document.body,
    // so it is no longer inside the frame even though the save targets it.
    return form.getAttribute('data-turbo-frame') === PROPERTY_MAIN_FRAME_ID;
}

function bindPropertyFlashLifecycle() {
    const scheduleFromMainFrame = (source, options = {}) => {
        const frame = document.getElementById(PROPERTY_MAIN_FRAME_ID);
        if (frame) {
            schedulePropertyFlash(frame, source, options);
        }
    };

    document.addEventListener('DOMContentLoaded', () => scheduleFromMainFrame('dom:ready', { force: true }));
    document.addEventListener('turbo:load', () => {
        const frame = document.getElementById(PROPERTY_MAIN_FRAME_ID);
        const hasFlash = Boolean(frame?.querySelector('[data-swal-flash]'));
        scheduleFromMainFrame('turbo:load', { force: hasFlash });
    });

    document.addEventListener('turbo:frame-load', (event) => {
        if (!(event.target instanceof HTMLElement) || event.target.id !== PROPERTY_MAIN_FRAME_ID) {
            return;
        }

        const frame = event.target;
        const hasFlash = Boolean(frame.querySelector('[data-swal-flash]'));
        schedulePropertyFlash(frame, 'turbo:frame-load', { force: hasFlash });
    });

    document.addEventListener('turbo:submit-start', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        // Remember modal ownership before Turbo replaces the frame. Some modal
        // forms are teleported to <body>, so the form can be detached from its
        // original view by the time turbo:submit-end fires.
        if (form.closest('[data-property-modal]')) {
            form.dataset.propertyModalSubmit = '1';
        }

        if (form.id === 'lease-form-wrapper' && form.closest(`#${PROPERTY_MAIN_FRAME_ID}`)) {
            window.clearLeaseCreateFormPersistedOpen?.();
        }
    });

    document.addEventListener('turbo:submit-end', (event) => {
        if (!event.detail?.success) {
            return;
        }

        const form = event.detail?.formSubmission?.formElement;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const wasModalSubmit = form.dataset.propertyModalSubmit === '1';
        delete form.dataset.propertyModalSubmit;
        if (!wasModalSubmit && !formSubmitsIntoPropertyMain(form)) {
            return;
        }

        if (wasModalSubmit) {
            // Close the owning dialog and any nested submodal only after the
            // server confirms the save. This applies consistently to every
            // Turbo-submitted modal form, not just leases.
            window.PropertyModalManager?.closeAll?.('form-save-success');
        }

        resetPropertyFlashDedupe('turbo:submit-end');

        // Frame HTML is updated before submit-end; drain flash from the new #property-main payload.
        requestAnimationFrame(() => {
            const frame = document.getElementById(PROPERTY_MAIN_FRAME_ID);
            if (!frame) {
                return;
            }

            const hasFlash = Boolean(frame.querySelector('[data-swal-flash]'));
            if (hasFlash) {
                schedulePropertyFlash(frame, 'turbo:submit-end', { force: true });
            }

            if (form.id === 'lease-form-wrapper') {
                window.clearLeaseCreateFormPersistedOpen?.();
            }

            // Some modal endpoints return a successful response without a
            // session flash. Give those saves the same visible confirmation.
            if (wasModalSubmit && !hasFlash) {
                window.setTimeout(() => {
                    if (document.querySelector('.swal2-popup.swal2-show')) return;
                    if (typeof window.Swal?.fire === 'function') {
                        window.Swal.fire({
                            icon: 'success',
                            title: 'Saved successfully',
                            timer: 2400,
                            showConfirmButton: false,
                        });
                    }
                }, 120);
            }
        });
    });

    window.addEventListener('popstate', () => resetPropertyFlashDedupe('popstate'));
}

bindPropertyFlashLifecycle();
