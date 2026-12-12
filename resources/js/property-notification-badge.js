function syncNotificationUnreadBadge(event) {
    const frame = event.target;
    const countMarker = frame?.querySelector?.('[data-notification-unread-count]');
    if (!countMarker) return;

    const count = Math.max(0, Number.parseInt(countMarker.dataset.notificationUnreadCount || '0', 10) || 0);
    document.querySelectorAll('[data-notification-unread-badge]').forEach((badge) => {
        badge.textContent = count > 99 ? '99+' : String(count);
        badge.classList.toggle('hidden', count === 0);
    });
}

document.addEventListener('turbo:frame-load', syncNotificationUnreadBadge);
