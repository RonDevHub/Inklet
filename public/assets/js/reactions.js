(() => {
    const panel = document.querySelector('[data-reactions]');
    if (!panel) return;

    const trigger = panel.querySelector('[data-reaction-trigger]');
    const picker = panel.querySelector('[data-reaction-picker]');
    const buttons = [...panel.querySelectorAll('[data-reaction]')];
    const status = panel.querySelector('[data-reaction-status]');
    const liveStatus = panel.querySelector('[data-reaction-live-status]');
    const csrf = panel.querySelector('[data-reaction-csrf]')?.value;
    let active = buttons.find(button => button.getAttribute('aria-pressed') === 'true')?.dataset.reaction || null;
    let saving = false;
    let polling = false;
    let mutationVersion = 0;
    let pollFailureReported = false;
    let pausePollingUntil = 0;

    const setPickerOpen = open => {
        picker.hidden = !open;
        trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    const updateCounts = (counts, selected) => {
        buttons.forEach(button => {
            const key = button.dataset.reaction;
            const total = panel.querySelector(`[data-reaction-total="${key}"]`);
            const count = Number(counts[key] || 0);
            total.querySelector('[data-count]').textContent = String(count);
            total.hidden = count === 0;
            total.classList.toggle('is-mine', key === selected);
            total.setAttribute('aria-label', `${button.dataset.label}, ${count} ${count === 1 ? 'reaction' : 'reactions'}`);
        });
    };

    const setActive = reaction => {
        active = reaction;
        buttons.forEach(button => {
            const selected = button.dataset.reaction === reaction;
            button.classList.toggle('is-selected', selected);
            button.setAttribute('aria-pressed', selected ? 'true' : 'false');
        });
        trigger.setAttribute('aria-label', reaction
            ? `Change or remove your ${buttons.find(button => button.dataset.reaction === reaction).dataset.label} reaction`
            : 'React to this post');
    };

    const submit = async reaction => {
        if (saving) return;
        mutationVersion += 1;
        saving = true;
        panel.setAttribute('aria-busy', 'true');
        status.textContent = 'Saving your reaction…';
        trigger.disabled = true;
        buttons.forEach(button => { button.disabled = true; });
        try {
            const body = new URLSearchParams({_csrf: csrf || '', reaction});
            const response = await fetch(panel.dataset.endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                body,
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.error || 'Your reaction could not be saved.');
            updateCounts(result.counts, result.current);
            setActive(result.current);
            setPickerOpen(false);
            status.textContent = result.current
                ? 'Your reaction has been saved.'
                : 'Your reaction has been removed.';
        } catch (error) {
            status.textContent = error instanceof Error ? error.message : 'Your reaction could not be saved.';
        } finally {
            saving = false;
            panel.removeAttribute('aria-busy');
            trigger.disabled = false;
            buttons.forEach(button => { button.disabled = false; });
        }
    };

    const refreshCounts = async () => {
        if (polling || saving || panel.hidden || document.visibilityState === 'hidden' || Date.now() < pausePollingUntil) return;
        polling = true;
        const requestVersion = mutationVersion;
        try {
            const response = await fetch(panel.dataset.endpoint, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {'Accept': 'application/json'},
                cache: 'no-store'
            });
            if (response.status === 404) {
                panel.hidden = true;
                return;
            }
            if (response.status === 429) {
                const retryAfter = Number(response.headers.get('Retry-After')) || 10;
                pausePollingUntil = Date.now() + retryAfter * 1000;
                throw new Error('Reaction totals are being refreshed too often.');
            }
            if (!response.ok) throw new Error('Reaction totals could not be refreshed.');
            const result = await response.json();
            if (requestVersion !== mutationVersion || saving) return;
            updateCounts(result.counts, result.current);
            setActive(result.current);
            if (pollFailureReported) {
                liveStatus.textContent = 'Live reaction totals have resumed.';
                pollFailureReported = false;
            }
        } catch {
            if (!pollFailureReported) {
                liveStatus.textContent = 'Live reaction totals are temporarily unavailable. Retrying shortly.';
                pollFailureReported = true;
            }
        } finally {
            polling = false;
        }
    };

    trigger.addEventListener('click', () => setPickerOpen(picker.hidden));
    buttons.forEach(button => button.addEventListener('click', () => {
        if (button.dataset.reaction !== active) {
            submit(button.dataset.reaction);
        } else {
            submit('');
        }
    }));
    document.addEventListener('click', event => {
        if (!panel.contains(event.target)) setPickerOpen(false);
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !picker.hidden) {
            setPickerOpen(false);
            trigger.focus();
        }
    });
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') refreshCounts();
    });
    window.setInterval(refreshCounts, 5000);
})();
