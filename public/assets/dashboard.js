document.addEventListener('DOMContentLoaded', () => {
    const navigationStatus = document.querySelector('#dashboard-navigation-status');
    let navigationSequence = 0;
    let pollFailureReported = false;
    let refreshInProgress = false;

    const visitDashboard = async (target, updateHistory = true) => {
        const currentSection = document.querySelector('.dashboard-posts');
        if (!currentSection) return;

        const sequence = ++navigationSequence;
        const url = new URL(target, window.location.href);
        currentSection.setAttribute('aria-busy', 'true');
        if (navigationStatus) navigationStatus.textContent = 'Loading posts…';

        try {
            const response = await fetch(url.href, {
                method: 'GET',
                headers: {
                    'Accept': 'text/html',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            });
            if (!response.ok) throw new Error('Dashboard request failed.');

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const nextSection = page.querySelector('.dashboard-posts');
            if (!nextSection) throw new Error('Dashboard content could not be loaded.');
            if (sequence !== navigationSequence) return;

            currentSection.replaceWith(nextSection);
            if (updateHistory) window.history.pushState({dashboard: true}, '', url.href);
            if (navigationStatus) navigationStatus.textContent = 'Posts updated.';
        } catch (error) {
            if (sequence !== navigationSequence) return;
            currentSection.removeAttribute('aria-busy');
            if (navigationStatus) navigationStatus.textContent = 'Could not update posts. Loading the page instead.';
            window.location.assign(url.href);
        }
    };

    const refreshPosts = async () => {
        const currentSection = document.querySelector('.dashboard-posts');
        if (!currentSection || document.visibilityState !== 'visible'
            || currentSection.getAttribute('aria-busy') === 'true' || refreshInProgress) {
            return;
        }

        refreshInProgress = true;
        const sequence = ++navigationSequence;
        try {
            const response = await fetch(window.location.href, {
                method: 'GET',
                headers: {
                    'Accept': 'text/html',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin',
                cache: 'no-store'
            });
            if (!response.ok) throw new Error('Dashboard request failed.');

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const nextSection = page.querySelector('.dashboard-posts');
            if (!nextSection) throw new Error('Dashboard content could not be loaded.');
            if (sequence !== navigationSequence) return;

            if (currentSection.innerHTML !== nextSection.innerHTML) {
                currentSection.replaceWith(nextSection);
            }
            if (pollFailureReported && window.InkletToast) {
                window.InkletToast.show('Live updates have resumed.', 'success');
            }
            pollFailureReported = false;
        } catch (error) {
            if (sequence !== navigationSequence) return;
            if (!pollFailureReported && window.InkletToast) {
                window.InkletToast.show('Could not refresh your posts. Will retry automatically.', 'error');
            }
            pollFailureReported = true;
        } finally {
            refreshInProgress = false;
        }
    };

    document.addEventListener('click', (event) => {
        const link = event.target.closest(
            '.dashboard-post-controls nav a, .dashboard-search a, .dashboard-pagination a'
        );
        if (!link || event.defaultPrevented || event.button !== 0
            || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
            || (link.target && link.target !== '_self')) {
            return;
        }

        const url = new URL(link.href, window.location.href);
        if (url.origin !== window.location.origin) return;
        event.preventDefault();
        return visitDashboard(url.href);
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (form.matches('.dashboard-search')) {
            event.preventDefault();
            const url = new URL(form.action, window.location.href);
            url.search = new URLSearchParams(new FormData(form)).toString();
            return visitDashboard(url.href);
        }

        if (form.id !== 'bulk-delete-form') return;
        const selected = document.querySelectorAll(
            'input[name="post_ids[]"][form="bulk-delete-form"]:checked'
        );
        if (selected.length === 0) {
            event.preventDefault();
            return;
        }

        const message = form.dataset.confirmMessage.replace('{count}', String(selected.length));
        if (!window.confirm(message)) event.preventDefault();
    });

    document.addEventListener('change', (event) => {
        if (!event.target.matches('input[name="post_ids[]"][form="bulk-delete-form"]')) return;
        const form = document.querySelector('#bulk-delete-form');
        if (!form) return;
        form.hidden = document.querySelector(
            'input[name="post_ids[]"][form="bulk-delete-form"]:checked'
        ) === null;
    });

    window.addEventListener('popstate', () => visitDashboard(window.location.href, false));
    window.setInterval(refreshPosts, 10000);
});
