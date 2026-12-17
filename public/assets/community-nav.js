document.addEventListener('DOMContentLoaded', () => {
    const link = document.querySelector('.community-messages-link');
    const badge = link ? link.querySelector('[data-unread-count]') : null;
    if (!link || !badge) return;

    let pollFailureReported = false;
    let refreshInProgress = false;

    const refreshUnreadCount = async () => {
        if (document.visibilityState !== 'visible' || refreshInProgress) return;
        refreshInProgress = true;
        try {
            const response = await fetch('/messages/unread-count', {
                method: 'GET',
                headers: {'Accept': 'application/json'},
                credentials: 'same-origin',
                cache: 'no-store'
            });
            if (!response.ok) throw new Error('Unread message request failed.');
            const payload = await response.json();
            if (!Number.isSafeInteger(payload.count) || payload.count < 0) {
                throw new Error('Unread message response was invalid.');
            }

            const count = payload.count;
            badge.textContent = count > 99 ? '99+' : String(count);
            badge.hidden = count === 0;
            link.setAttribute('aria-label', count > 0 ? `Messages, ${count} unread` : 'Messages');
            link.title = count > 0 ? `${count} unread messages` : 'Messages';
            if (pollFailureReported && window.InkletToast) {
                window.InkletToast.show('Live message updates have resumed.', 'success');
            }
            pollFailureReported = false;
        } catch (error) {
            if (!pollFailureReported && window.InkletToast) {
                window.InkletToast.show('Could not update unread messages. Will retry automatically.', 'error');
            }
            pollFailureReported = true;
        } finally {
            refreshInProgress = false;
        }
    };

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') refreshUnreadCount();
    });
    refreshUnreadCount();
    window.setInterval(refreshUnreadCount, 5000);
});
