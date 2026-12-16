document.addEventListener('DOMContentLoaded', () => {
    const openDialog = (dialog) => {
        if (dialog.open) return;
        if (typeof dialog.showModal === 'function') {
            dialog.showModal();
        } else {
            dialog.classList.add('confirm-dialog--fallback-open');
            dialog.setAttribute('open', '');
        }
    };
    const closeDialog = (dialog) => {
        if (typeof dialog.close === 'function') {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
        }
        dialog.classList.remove('confirm-dialog--fallback-open');
    };

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-confirm-open]');
        if (trigger) {
            const dialogId = trigger.getAttribute('data-confirm-open');
            const dialog = dialogId ? document.getElementById(dialogId) : null;
            if (dialog) openDialog(dialog);
            return;
        }

        const closeButton = event.target.closest('[data-confirm-close]');
        if (closeButton) {
            const dialog = closeButton.closest('dialog');
            if (dialog) closeDialog(dialog);
            return;
        }

        const dialog = event.target.closest('dialog.confirm-dialog[open]');
        if (dialog && event.target === dialog) closeDialog(dialog);
    });

    document.querySelectorAll('dialog[data-confirm-autoshow]').forEach((dialog) => {
        openDialog(dialog);
    });
});
