(() => {
    const form = document.getElementById('editor-form');
    const body = document.getElementById('editor-body');
    const preview = document.getElementById('editor-preview');
    const status = document.getElementById('editor-status');
    const restoreButton = document.getElementById('restore-draft');
    const previewToggle = document.getElementById('preview-toggle');
    const writeMode = document.getElementById('write-mode');
    const previewPanel = document.getElementById('preview-panel');
    const editorGrid = document.getElementById('editor-grid');
    const editor = document.getElementById('writing-editor');
    const themeLight = document.getElementById('editor-theme-light');
    const themeDark = document.getElementById('editor-theme-dark');
    if (!form || !body || !preview || !status || !restoreButton || !previewToggle || !writeMode || !previewPanel || !editorGrid) return;

    const key = `inklet-editor:${form.dataset.userId}:${window.location.pathname}`;
    const pendingKey = `inklet-editor-pending:${form.dataset.userId}`;
    const fields = ['title', 'excerpt', 'tags', 'body_markdown', 'status'];
    const values = () => Object.fromEntries(fields.map((name) => [name, form.elements.namedItem(name).value]));
    const setValues = (draft) => fields.forEach((name) => {
        if (typeof draft[name] === 'string') form.elements.namedItem(name).value = draft[name];
    });
    const matchesCurrent = (draft) => fields.every((name) => {
        const current = form.elements.namedItem(name).value;
        if (typeof draft[name] !== 'string') return false;
        if (name === 'tags') {
            const normalize = (value) => [...new Set(value.split(',').map((tag) => tag.trim()).filter(Boolean))].sort().join('\n');
            return normalize(draft[name]) === normalize(current);
        }
        return ['title', 'excerpt'].includes(name) ? draft[name].trim() === current.trim() : draft[name] === current;
    });
    let previewSequence = 0;
    let previewTimer;
    let saveTimer;

    if (editor && themeLight && themeDark) {
        const applyTheme = (theme) => {
            const dark = theme === 'dark';
            editor.dataset.theme = dark ? 'dark' : 'light';
            themeLight.setAttribute('aria-pressed', String(!dark));
            themeDark.setAttribute('aria-pressed', String(dark));
        };
        try {
            applyTheme(localStorage.getItem('inklet-editor-theme'));
        } catch (error) {
            status.textContent = 'The editor color cannot be saved in this browser.';
        }
        const selectTheme = (theme) => {
            applyTheme(theme);
            try {
                localStorage.setItem('inklet-editor-theme', theme);
            } catch (error) {
                status.textContent = 'The editor color cannot be saved in this browser.';
            }
        };
        themeLight.addEventListener('click', () => selectTheme('light'));
        themeDark.addEventListener('click', () => selectTheme('dark'));
    }

    const tagsInput = form.elements.namedItem('tags');
    const tagButtons = editor ? editor.querySelectorAll('.editor-tag') : [];
    const selectedTags = () => tagsInput.value.split(',').map((tag) => tag.trim()).filter(Boolean);
    const updateTagButtons = () => tagButtons.forEach((button) => {
        button.setAttribute('aria-pressed', String(selectedTags().includes(button.dataset.tag)));
    });
    tagButtons.forEach((button) => button.addEventListener('click', () => {
        const tags = selectedTags();
        const index = tags.indexOf(button.dataset.tag);
        if (index >= 0) tags.splice(index, 1);
        else if (tags.length < 10) tags.push(button.dataset.tag);
        else {
            status.textContent = 'You can select a maximum of ten tags.';
            return;
        }
        tagsInput.value = tags.join(', ');
        updateTagButtons();
        saveDraft();
    }));
    tagsInput.addEventListener('input', updateTagButtons);
    updateTagButtons();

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
                if (!response.ok) throw new Error(result.error || 'Preview could not be loaded.');
                preview.innerHTML = result.html;
            } catch (error) {
                if (sequence === previewSequence) status.textContent = error.message;
            }
        }, 300);
    };

    const setPreviewMode = (enabled) => {
        previewPanel.hidden = !enabled;
        body.hidden = enabled;
        previewToggle.setAttribute('aria-pressed', String(enabled));
        writeMode.setAttribute('aria-pressed', String(!enabled));
        updatePreview();
    };
    previewToggle.addEventListener('click', () => setPreviewMode(true));
    writeMode.addEventListener('click', () => {
        setPreviewMode(false);
        body.focus();
    });
    body.addEventListener('invalid', () => setPreviewMode(false));

    const saveDraft = (immediate = false) => {
        window.clearTimeout(saveTimer);
        const persist = () => {
            try {
                sessionStorage.setItem(key, JSON.stringify(values()));
                status.textContent = 'Temporarily stored for this browser session. Please save as a draft to secure the post permanently.';
            } catch (error) {
                status.textContent = 'Local caching is not available in this browser.';
            }
        };
        if (immediate) {
            persist();
        } else {
            saveTimer = window.setTimeout(persist, 500);
        }
    };

    try {
        const pending = sessionStorage.getItem(pendingKey);
        if (form.dataset.saved === '1' && pending) {
            const saved = sessionStorage.getItem(pending);
            if (saved && matchesCurrent(JSON.parse(saved))) sessionStorage.removeItem(pending);
            sessionStorage.removeItem(pendingKey);
        }
        const stored = sessionStorage.getItem(key);
        if (stored) {
            const draft = JSON.parse(stored);
            if (matchesCurrent(draft)) {
                sessionStorage.removeItem(key);
            } else {
                restoreButton.hidden = false;
                restoreButton.addEventListener('click', () => {
                    setValues(draft);
                    updateTagButtons();
                    restoreButton.hidden = true;
                    updatePreview();
                    saveDraft();
                }, {once: true});
            }
        }
    } catch (error) {
        status.textContent = 'The saved local draft could not be read.';
    }

    form.addEventListener('input', () => {
        updatePreview();
        saveDraft();
    });
    form.addEventListener('submit', (event) => {
        if (event.submitter && ['draft', 'published'].includes(event.submitter.value)) {
            form.elements.namedItem('status').value = event.submitter.value;
        }
        saveDraft(true);
        try {
            sessionStorage.setItem(pendingKey, key);
        } catch (error) {
            status.textContent = 'Local caching is not available in this browser.';
        }
    });
    updatePreview();
})();
