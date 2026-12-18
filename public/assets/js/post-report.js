(() => {
    const actions = document.querySelector('[data-post-actions]');
    if (!actions) return;

    const trigger = actions.querySelector('[data-report-trigger]');
    const panel = actions.querySelector('[data-report-panel]');
    if (!trigger || !panel) return;

    const setOpen = open => {
        panel.hidden = !open;
        trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    trigger.addEventListener('click', () => setOpen(panel.hidden));
    document.addEventListener('click', event => {
        if (!panel.contains(event.target) && !trigger.contains(event.target)) setOpen(false);
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !panel.hidden) {
            setOpen(false);
            trigger.focus();
        }
    });
})();
