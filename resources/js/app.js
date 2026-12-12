import './bootstrap';
import './swal-init';
import './superadmin-auto-filter';
import { initSuperAdminDashboardCharts } from './superadmin-dashboard';
import './property-auto-filter';
import './property-filter-cascade';
import './property-flash-lifecycle';
import './property-portal-ui';
import './property-statement-tenant-search';
import './property-statement-unit-grid';
import './property-statement-split';
import './tenant-statement-frame';
import './property-statement-preview-modals';
import './property-page-modals';
import './property-modal-manager';
import './property-form-modal';
import './property-lease-row-actions';
import './property-dropdown-cleanup';
import './property-notification-badge';
import './property-export-dropdowns';
import './property-workspace-ui';
import './property-row-alerts';
import './property-workspace-tabs';
import './property-bulk-actions';
import './property-employee-portfolio';
import './lease-form-modals';
import './property-portal-turbo';
import './loan-portal-turbo';
import './loan-form-modal';
import './staff-module-switch';
import './property-quick-create-select';
import './property-searchable-select';
import './property-listing-publish';
import './property-invoice-create-sync';
import './property-payment-reversal';
import './property-dashboard';
import './property-money-in';
import './collections-overview';
import './maintenance-media';
import './utility-analytics';
import './utility-operations';
import './utility-revenue-page-modals';
import './amount-input-safety';
import './form-field-requirements';
import './profile-photo-optimizer';
import { registerLoanWorkspaceAlpine } from './loan-workspace';

import Alpine from 'alpinejs';
import { Chart, registerables } from 'chart.js';
import { propertyModalState } from './property-modal-manager';

window.Alpine = Alpine;
Chart.register(...registerables);
window.Chart = Chart;
const refreshSuperAdminCharts = () => initSuperAdminDashboardCharts(Chart);
document.addEventListener('DOMContentLoaded', refreshSuperAdminCharts);
document.addEventListener('turbo:load', refreshSuperAdminCharts);
document.addEventListener('turbo:frame-load', refreshSuperAdminCharts);

let superAdminFrameLoadingDelay = null;
let superAdminFrameLoadingFailsafe = null;

function setSuperAdminFrameLoading(isLoading) {
    const indicator = document.getElementById('superadmin-frame-loading');
    if (superAdminFrameLoadingDelay !== null) {
        window.clearTimeout(superAdminFrameLoadingDelay);
        superAdminFrameLoadingDelay = null;
    }
    if (superAdminFrameLoadingFailsafe !== null) {
        window.clearTimeout(superAdminFrameLoadingFailsafe);
        superAdminFrameLoadingFailsafe = null;
    }
    if (!indicator) return;

    if (!isLoading) {
        indicator.classList.add('hidden');
        indicator.classList.remove('flex');
        return;
    }

    // Ignore fast frame visits and preloads so the blocking layer does not flash
    // over a page that is already usable.
    superAdminFrameLoadingDelay = window.setTimeout(() => {
        indicator.classList.remove('hidden');
        indicator.classList.add('flex');
        superAdminFrameLoadingDelay = null;
    }, 180);

    // A canceled/failed Turbo request must never leave the blocking overlay on screen.
    // Start the failsafe at request time, including while the short delay is pending.
    if (isLoading) {
        superAdminFrameLoadingFailsafe = window.setTimeout(() => setSuperAdminFrameLoading(false), 15000);
    }
}

document.addEventListener('turbo:before-fetch-request', (event) => {
    const target = event.target;
    if (target instanceof HTMLElement && target.closest('turbo-frame#superadmin-main')) {
        setSuperAdminFrameLoading(true);
    }
});
document.addEventListener('turbo:frame-load', (event) => {
    if (event.target instanceof HTMLElement && event.target.id === 'superadmin-main') setSuperAdminFrameLoading(false);
});
document.addEventListener('turbo:frame-render', (event) => {
    if (event.target instanceof HTMLElement && event.target.id === 'superadmin-main') setSuperAdminFrameLoading(false);
});
document.addEventListener('turbo:frame-missing', (event) => {
    if (event.target instanceof HTMLElement && event.target.id === 'superadmin-main') setSuperAdminFrameLoading(false);
});
document.addEventListener('turbo:fetch-request-error', (event) => {
    if (event.target instanceof HTMLElement && event.target.closest('turbo-frame#superadmin-main')) setSuperAdminFrameLoading(false);
});
// A full-page Turbo visit replaces the frame shell; any pending frame request
// belongs to the page being left and must not keep its overlay visible.
document.addEventListener('turbo:before-visit', () => setSuperAdminFrameLoading(false));
document.addEventListener('turbo:load', () => setSuperAdminFrameLoading(false));
window.addEventListener('pagehide', () => setSuperAdminFrameLoading(false));

/** Sidebar accordion groups: survives Turbo navigations (sessionStorage). */
function persistedSidebarAccordion(storageKey) {
    return (groupName, routeDefaultOpen) => ({
        open: Boolean(routeDefaultOpen),
        init() {
            try {
                const raw = sessionStorage.getItem(storageKey);
                const map = raw ? JSON.parse(raw) : {};
                if (Object.prototype.hasOwnProperty.call(map, groupName)) {
                    this.open = Boolean(map[groupName]);
                }
            } catch {
                // ignore corrupt storage
            }
        },
        toggleGroup() {
            this.open = !this.open;
            try {
                const raw = sessionStorage.getItem(storageKey);
                const map = raw ? JSON.parse(raw) : {};
                map[groupName] = this.open;
                sessionStorage.setItem(storageKey, JSON.stringify(map));
            } catch {
                // ignore quota / private mode
            }
        },
    });
}

Alpine.data('loanSidebarGroup', persistedSidebarAccordion('loan.sidebar.openGroups'));
Alpine.data('propertySidebarGroup', persistedSidebarAccordion('property.sidebar.openGroups'));
Alpine.data('propertyModalState', propertyModalState);
registerLoanWorkspaceAlpine(Alpine);

Alpine.start();
