document.addEventListener('DOMContentLoaded', () => {
    const stack = document.querySelector('#toast-stack');
    if (!stack) return;

    const messages = [...document.querySelectorAll('[data-toast]')];
    if (messages.length > 0) {
        const url = new URL(window.location.href);
        const oneTimeParameters = [
            'captcha_saved',
            'count',
            'created',
            'deleted',
            'disconnected',
            'error',
            'mastodon_existing',
            'mastodon_queued',
            'bluesky_existing',
            'bluesky_queued',
            'blog_deleted',
            'report_error',
            'reported',
            'saved',
            'scheduled',
            'sent',
            'smtp_saved',
            'smtp_test',
            'social_check',
            'verified',
            'verification_pending',
            'verification_requested'
        ];
        let urlChanged = false;
        oneTimeParameters.forEach(parameter => {
            if (url.searchParams.has(parameter)) {
                url.searchParams.delete(parameter);
                urlChanged = true;
            }
        });
        if (urlChanged) {
            window.history.replaceState(window.history.state, '', url.toString());
        }
    }

    const show = (message, type = 'info', duration = 7000) => {
        const text = String(message || '').trim();
        if (!text) return;
        const translatedText = window.InkletI18n
            ? window.InkletI18n.translate(text)
            : text;

        const toastType = ['success', 'error', 'info'].includes(type) ? type : 'info';
        const toast = document.createElement('div');
        toast.className = `toast toast--${toastType}`;
        toast.setAttribute('role', toastType === 'error' ? 'alert' : 'status');

        const content = document.createElement('span');
        content.className = 'toast__message';
        content.textContent = translatedText;

        const dismiss = document.createElement('button');
        dismiss.className = 'toast__dismiss';
        dismiss.type = 'button';
        dismiss.setAttribute('aria-label', 'Dismiss notification');
        dismiss.textContent = '×';
        dismiss.addEventListener('click', () => toast.remove());

        toast.append(content, dismiss);
        stack.append(toast);
        while (stack.children.length > 5) stack.firstElementChild.remove();

        const timeout = Number.isFinite(duration) ? Math.max(1000, duration) : 7000;
        window.setTimeout(() => toast.remove(), timeout);
    };

    window.InkletToast = {show};
    window.addEventListener('inklet:toast', (event) => {
        const detail = event.detail || {};
        show(detail.message, detail.type, detail.duration);
    });

    messages.forEach((message) => {
        show(message.textContent, message.dataset.toast);
        message.remove();
    });
});
