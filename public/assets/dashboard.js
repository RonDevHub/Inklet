document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('#bulk-delete-form');
    if (!form) {
        return;
    }

    const checkboxes = Array.from(document.querySelectorAll(
        'input[name="post_ids[]"][form="bulk-delete-form"]'
    ));
    const updateDeleteButton = () => {
        form.hidden = !checkboxes.some((checkbox) => checkbox.checked);
    };
    checkboxes.forEach((checkbox) => {
        checkbox.addEventListener('change', updateDeleteButton);
    });
    updateDeleteButton();

    form.addEventListener('submit', (event) => {
        const selected = document.querySelectorAll(
            'input[name="post_ids[]"][form="bulk-delete-form"]:checked'
        );
        if (selected.length === 0) {
            event.preventDefault();
            return;
        }

        const message = form.dataset.confirmMessage.replace('{count}', String(selected.length));
        if (!window.confirm(message)) {
            event.preventDefault();
        }
    });
});
