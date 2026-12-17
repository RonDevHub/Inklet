document.addEventListener('DOMContentLoaded', () => {
    const stack = document.querySelector('#toast-stack');
    if (!stack) return;

    const show = (message, type = 'info', duration = 7000) => {
        const text = String(message || '').trim();
        if (!text) return;

        const toastType = ['success', 'error', 'info'].includes(type) ? type : 'info';
        const toast = document.createElement('div');
        toast.className = `toast toast--${toastType}`;
        toast.setAttribute('role', toastType === 'error' ? 'alert' : 'status');

        const content = document.createElement('span');
        content.className = 'toast__message';
        content.textContent = text;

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

    document.querySelectorAll('[data-toast]').forEach((message) => {
        show(message.textContent, message.dataset.toast);
        message.remove();
    });
});
