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

let superAdminFrameLoadingTimer = null;

function setSuperAdminFrameLoading(isLoading) {
    const indicator = document.getElementById('superadmin-frame-loading');
    if (superAdminFrameLoadingTimer !== null) {
        window.clearTimeout(superAdminFrameLoadingTimer);
        superAdminFrameLoadingTimer = null;
    }
    if (!indicator) return;
    indicator.classList.toggle('hidden', !isLoading);
    indicator.classList.toggle('flex', isLoading);

    // A canceled/failed Turbo request must never leave the blocking overlay on screen.
    if (isLoading) {
        superAdminFrameLoadingTimer = window.setTimeout(() => setSuperAdminFrameLoading(false), 15000);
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
