document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-confirm-open]').forEach((button) => {
        button.addEventListener('click', () => {
            const dialogId = button.getAttribute('data-confirm-open');
            const dialog = dialogId ? document.getElementById(dialogId) : null;
            if (dialog && typeof dialog.showModal === 'function') {
                dialog.showModal();
            }
        });
    });

    document.querySelectorAll('[data-confirm-close]').forEach((button) => {
        button.addEventListener('click', () => {
            const dialog = button.closest('dialog');
            if (dialog && typeof dialog.close === 'function') {
                dialog.close();
            }
        });
    });

    document.querySelectorAll('dialog.confirm-dialog').forEach((dialog) => {
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                dialog.close();
            }
        });
    });

    document.querySelectorAll('dialog[data-confirm-autoshow]').forEach((dialog) => {
        if (typeof dialog.showModal === 'function') {
            dialog.showModal();
        }
    });
});
