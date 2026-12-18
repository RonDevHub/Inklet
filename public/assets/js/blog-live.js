document.addEventListener('DOMContentLoaded', () => {
    let pollFailureReported = false;
    let refreshInProgress = false;

    const refreshPosts = async () => {
        const currentFeed = document.querySelector('[data-live-feed]');
        if (!currentFeed || document.visibilityState !== 'visible' || refreshInProgress) return;

        refreshInProgress = true;
        try {
            const response = await fetch(window.location.href, {
                method: 'GET',
                headers: {'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest'},
                credentials: 'same-origin',
                cache: 'no-store'
            });
            if (!response.ok) throw new Error('Blog request failed.');

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const nextFeed = page.querySelector('[data-live-feed]');
            if (!nextFeed) throw new Error('Blog posts could not be loaded.');

            if (currentFeed.innerHTML !== nextFeed.innerHTML) currentFeed.replaceWith(nextFeed);
            if (pollFailureReported && window.InkletToast) {
                window.InkletToast.show('Live blog updates have resumed.', 'success');
            }
            pollFailureReported = false;
        } catch (error) {
            if (!pollFailureReported && window.InkletToast) {
                window.InkletToast.show('Could not refresh blog posts. Will retry automatically.', 'error');
            }
            pollFailureReported = true;
        } finally {
            refreshInProgress = false;
        }
    };

    window.setInterval(refreshPosts, 10000);
});
