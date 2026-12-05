document.addEventListener('DOMContentLoaded', () => {
    const tabs = Array.from(document.querySelectorAll('[role="tab"][data-tab]'));
    const panels = Array.from(document.querySelectorAll('.admin-tab-panel'));
    const activate = (tab, moveFocus) => {
        tabs.forEach((item) => {
            const selected = item === tab;
            item.setAttribute('aria-selected', selected ? 'true' : 'false');
            item.tabIndex = selected ? 0 : -1;
        });
        panels.forEach((panel) => {
            panel.hidden = panel.id !== tab.dataset.tab;
        });
        if (moveFocus) {
            tab.focus();
        }
    };

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => activate(tab, false));
        tab.addEventListener('keydown', (event) => {
            let nextIndex = index;
            if (event.key === 'ArrowRight') {
                nextIndex = (index + 1) % tabs.length;
            } else if (event.key === 'ArrowLeft') {
                nextIndex = (index - 1 + tabs.length) % tabs.length;
            } else if (event.key === 'Home') {
                nextIndex = 0;
            } else if (event.key === 'End') {
                nextIndex = tabs.length - 1;
            } else {
                return;
            }
            event.preventDefault();
            activate(tabs[nextIndex], true);
        });
    });

    const mode = document.querySelector('#mode');
    const updateRegistrationFields = () => {
        if (!mode) {
            return;
        }
        const singleMode = mode.value === 'single';
        document.querySelectorAll('[data-multi-only]').forEach((label) => {
            const input = label.querySelector('input');
            if (input) {
                input.disabled = singleMode;
            }
            label.classList.toggle('admin-disabled', singleMode);
        });
    };
    if (mode) {
        mode.addEventListener('change', updateRegistrationFields);
        updateRegistrationFields();
    }
});
