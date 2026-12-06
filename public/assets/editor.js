(() => {
    const form = document.getElementById('editor-form');
    const body = document.getElementById('editor-body');
    const preview = document.getElementById('editor-preview');
    const status = document.getElementById('editor-status');
    const restoreButton = document.getElementById('restore-draft');
    const previewToggle = document.getElementById('preview-toggle');
    const previewPanel = document.getElementById('preview-panel');
    const editorGrid = document.getElementById('editor-grid');
    if (!form || !body || !preview || !status || !restoreButton || !previewToggle || !previewPanel || !editorGrid) return;

    const key = `inklet-editor:${form.dataset.userId}:${window.location.pathname}`;
    const fields = ['title', 'excerpt', 'tags', 'body_markdown', 'status'];
    const values = () => Object.fromEntries(fields.map((name) => [name, form.elements.namedItem(name).value]));
    const setValues = (draft) => fields.forEach((name) => {
        if (typeof draft[name] === 'string') form.elements.namedItem(name).value = draft[name];
    });
    const matchesCurrent = (draft) => fields.every((name) => draft[name] === form.elements.namedItem(name).value);
    let previewSequence = 0;
    let previewTimer;
    let saveTimer;

    const updatePreview = () => {
        const sequence = ++previewSequence;
        window.clearTimeout(previewTimer);
        if (previewPanel.hidden) return;
        previewTimer = window.setTimeout(async () => {
            const data = new URLSearchParams();
            data.set('_csrf', form.elements.namedItem('_csrf').value);
            data.set('body_markdown', body.value);
            try {
                const response = await fetch('/editor/preview', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                    body: data.toString(),
                    credentials: 'same-origin'
                });
                const result = await response.json();
                if (sequence !== previewSequence) return;
                if (!response.ok) throw new Error(result.error || 'Vorschau konnte nicht geladen werden.');
                preview.innerHTML = result.html;
            } catch (error) {
                if (sequence === previewSequence) status.textContent = error.message;
            }
        }, 300);
    };

    previewToggle.addEventListener('click', () => {
        previewPanel.hidden = !previewPanel.hidden;
        previewToggle.setAttribute('aria-expanded', String(!previewPanel.hidden));
        previewToggle.textContent = previewPanel.hidden ? 'Live-Vorschau einblenden' : 'Live-Vorschau ausblenden';
        editorGrid.classList.toggle('preview-hidden', previewPanel.hidden);
        updatePreview();
    });

    const saveDraft = (immediate = false) => {
        window.clearTimeout(saveTimer);
        const persist = () => {
            try {
                sessionStorage.setItem(key, JSON.stringify(values()));
                status.textContent = 'Entwurf wird für diese Browsersitzung lokal zwischengespeichert.';
            } catch (error) {
                status.textContent = 'Lokales Zwischenspeichern ist in diesem Browser nicht verfügbar.';
            }
        };
        if (immediate) {
            persist();
        } else {
            saveTimer = window.setTimeout(persist, 500);
        }
    };

    try {
        const stored = sessionStorage.getItem(key);
        if (stored) {
            const draft = JSON.parse(stored);
            if (matchesCurrent(draft)) {
                sessionStorage.removeItem(key);
            } else {
                restoreButton.hidden = false;
                restoreButton.addEventListener('click', () => {
                    setValues(draft);
                    restoreButton.hidden = true;
                    updatePreview();
                    saveDraft();
                }, {once: true});
            }
        }
    } catch (error) {
        status.textContent = 'Der gespeicherte lokale Entwurf konnte nicht gelesen werden.';
    }

    form.addEventListener('input', () => {
        updatePreview();
        saveDraft();
    });
    form.addEventListener('submit', () => saveDraft(true));
    form.elements.namedItem('status').addEventListener('change', saveDraft);
    updatePreview();
})();
