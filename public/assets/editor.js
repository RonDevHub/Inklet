(() => {
    const form = document.getElementById('editor-form');
    const body = document.getElementById('editor-body');
    const preview = document.getElementById('editor-preview');
    const status = document.getElementById('editor-status');
    const restoreButton = document.getElementById('restore-draft');
    const localDraftNotice = document.getElementById('editor-local-draft-notice');
    const dismissLocalDraftButton = document.getElementById('dismiss-local-draft');
    const modeToggle = document.getElementById('editor-mode-toggle');
    const writeModeIcon = document.getElementById('editor-mode-icon-write');
    const previewModeIcon = document.getElementById('editor-mode-icon-preview');
    const previewPanel = document.getElementById('preview-panel');
    const editorGrid = document.getElementById('editor-grid');
    const writingPanel = document.getElementById('editor-writing-panel');
    const wordCountValue = document.getElementById('editor-word-count-value');
    const editor = document.getElementById('writing-editor');
    const publishButton = document.getElementById('editor-publish');
    const publishMenu = document.getElementById('editor-publish-menu');
    const publishAtInput = document.getElementById('editor-publish-at');
    const publishTimezoneInput = document.getElementById('editor-publish-timezone');
    const publishNowButton = document.getElementById('editor-publish-now');
    const scheduleStatus = document.getElementById('editor-schedule-status');
    const saveDraftButton = document.getElementById('editor-save-draft');
    const themeToggle = document.getElementById('editor-theme-toggle');
    const themeLightIcon = document.getElementById('editor-theme-icon-light');
    const themeDarkIcon = document.getElementById('editor-theme-icon-dark');
    const toolbar = document.getElementById('editor-toolbar');
    const toolbarToggle = document.getElementById('editor-toolbar-toggle');
    if (!form || !body || !preview || !status || !restoreButton || !modeToggle || !writeModeIcon
        || !previewModeIcon || !previewPanel || !editorGrid || !writingPanel || !wordCountValue
        || !themeToggle || !themeLightIcon || !themeDarkIcon) return;

    let key = `inklet-editor:${form.dataset.userId}:${window.location.pathname}`;
    const pendingKey = `inklet-editor-pending:${form.dataset.userId}`;
    const fields = ['title', 'excerpt', 'tags', 'body_markdown', 'status', 'editor_media_ids', 'editor_media_data', 'editor_token'];
    const contentFields = ['title', 'excerpt', 'tags', 'body_markdown', 'status'];
    const values = () => Object.fromEntries(fields.map((name) => [name, form.elements.namedItem(name).value]));
    let autosaveDirty = false;
    let lastAutosavedSnapshot = JSON.stringify(values());
    let autosaveInterval = null;
    let autosaveInProgress = false;
    let isSubmitting = false;
    const setValues = (draft) => fields.forEach((name) => {
        if (typeof draft[name] === 'string') form.elements.namedItem(name).value = draft[name];
    });
    const matchesFields = (draft, names) => names.every((name) => {
        const current = form.elements.namedItem(name).value;
        if (name === 'editor_token') return true;
        if (typeof draft[name] !== 'string') {
            return ['editor_media_ids', 'editor_media_data', 'editor_token'].includes(name) && current === '';
        }
        if (name === 'tags') {
            const normalize = (value) => [...new Set(value.split(',').map((tag) => tag.trim()).filter(Boolean))].sort().join('\n');
            return normalize(draft[name]) === normalize(current);
        }
        return ['title', 'excerpt'].includes(name) ? draft[name].trim() === current.trim() : draft[name] === current;
    });
    const matchesCurrent = (draft) => matchesFields(draft, fields);
    const matchesSavedContent = (draft) => matchesFields(draft, contentFields);
    let previewSequence = 0;
    let previewTimer;
    let wordCountSequence = 0;
    let wordCountTimer;
    let lastWordCountSource = body.value;
    let saveTimer;
    const setIconHidden = (icon, hidden) => {
        if (hidden) icon.setAttribute('hidden', '');
        else icon.removeAttribute('hidden');
    };
    const toolbarMenus = editor.querySelectorAll('.editor-toolbar-tools details');
    const closePublishMenu = () => {
        if (!publishMenu || !publishButton) return;
        publishMenu.hidden = true;
        publishButton.setAttribute('aria-expanded', 'false');
    };
    document.addEventListener('click', (event) => {
        for (const menu of toolbarMenus) {
            if (menu.open && !menu.contains(event.target)) menu.open = false;
        }
        if (publishButton && publishMenu && !publishMenu.hidden
            && !publishMenu.contains(event.target)
            && !publishButton.contains(event.target)) {
            closePublishMenu();
        }
    });

    if (toolbar && toolbarToggle) {
        const setToolbarExpanded = (expanded) => {
            toolbar.classList.toggle('is-collapsed', !expanded);
            toolbarToggle.setAttribute('aria-expanded', String(expanded));
            toolbarToggle.setAttribute('aria-label', expanded ? 'Hide editing tools' : 'Show editing tools');
            toolbarToggle.title = expanded ? 'Hide editing tools' : 'Show editing tools';
        };
        const startCollapsed = typeof window.matchMedia === 'function'
            && window.matchMedia('(max-width: 700px)').matches;
        setToolbarExpanded(!startCollapsed);
        toolbarToggle.addEventListener('click', () => {
            setToolbarExpanded(toolbarToggle.getAttribute('aria-expanded') !== 'true');
        });
    }

    if (editor) {
        const applyTheme = (theme) => {
            const dark = theme === 'dark';
            editor.dataset.theme = dark ? 'dark' : 'light';
            themeToggle.setAttribute('aria-pressed', String(dark));
            themeToggle.setAttribute('aria-label', dark ? 'Switch to light editor theme' : 'Switch to dark editor theme');
            themeToggle.title = dark ? 'Switch to light editor theme' : 'Switch to dark editor theme';
            setIconHidden(themeLightIcon, dark);
            setIconHidden(themeDarkIcon, !dark);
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
        themeToggle.addEventListener('click', () => {
            selectTheme(editor.dataset.theme === 'dark' ? 'light' : 'dark');
        });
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

    const setWordCount = (count) => {
        wordCountValue.textContent = new Intl.NumberFormat().format(count);
    };
    const updateWordCount = (source) => {
        const sequence = ++wordCountSequence;
        window.clearTimeout(wordCountTimer);
        wordCountTimer = window.setTimeout(async () => {
            const data = new URLSearchParams();
            data.set('_csrf', form.elements.namedItem('_csrf').value);
            data.set('body_markdown', source);
            data.set('word_count_only', '1');
            try {
                const response = await fetch('/editor/preview', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                    body: data.toString(),
                    credentials: 'same-origin'
                });
                const result = await response.json();
                if (sequence !== wordCountSequence) return;
                if (!response.ok) throw new Error(result.error || 'Word count could not be updated.');
                if (!Number.isSafeInteger(result.word_count) || result.word_count < 0) {
                    throw new Error('Word count could not be updated.');
                }
                setWordCount(result.word_count);
                lastWordCountSource = source;
            } catch (error) {
                if (sequence === wordCountSequence) status.textContent = error.message;
            }
        }, 300);
    };
    const updatePreview = () => {
        const source = body.value;
        if (previewPanel.hidden) {
            if (source !== lastWordCountSource) updateWordCount(source);
        } else {
            window.clearTimeout(wordCountTimer);
            wordCountSequence++;
        }
        const sequence = ++previewSequence;
        window.clearTimeout(previewTimer);
        if (previewPanel.hidden) return;
        previewTimer = window.setTimeout(async () => {
            const data = new URLSearchParams();
            data.set('_csrf', form.elements.namedItem('_csrf').value);
            data.set('body_markdown', source);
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
                if (!Number.isSafeInteger(result.word_count) || result.word_count < 0) {
                    throw new Error('Word count could not be updated.');
                }
                setWordCount(result.word_count);
                lastWordCountSource = source;
                preview.innerHTML = result.html;
            } catch (error) {
                if (sequence === previewSequence) status.textContent = error.message;
            }
        }, 300);
    };

    const setPreviewMode = (enabled) => {
        previewPanel.hidden = !enabled;
        writingPanel.hidden = enabled;
        body.hidden = enabled;
        modeToggle.setAttribute('aria-pressed', String(enabled));
        modeToggle.setAttribute('aria-label', enabled ? 'Switch to writing mode' : 'Switch to preview mode');
        modeToggle.title = enabled ? 'Switch to writing mode' : 'Switch to preview mode';
        setIconHidden(writeModeIcon, enabled);
        setIconHidden(previewModeIcon, !enabled);
        updatePreview();
    };
    const localDateTimeValue = (date) => {
        const localDate = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
        return localDate.toISOString().slice(0, 16);
    };
    const localTimeZone = () => Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
    if (publishButton && publishMenu && publishAtInput && publishTimezoneInput) {
        publishTimezoneInput.value = localTimeZone();
        const scheduledAt = Number(publishAtInput.dataset.scheduledAt);
        if (!publishAtInput.value && Number.isSafeInteger(scheduledAt) && scheduledAt > 0) {
            publishAtInput.value = localDateTimeValue(new Date(scheduledAt * 1000));
        }
        if (scheduleStatus && Number.isSafeInteger(scheduledAt) && scheduledAt > 0) {
            scheduleStatus.textContent = `Scheduled to publish on ${new Date(scheduledAt * 1000).toLocaleString()}.`;
            scheduleStatus.hidden = false;
        }
        const updateScheduleMinimum = () => {
            const earliest = new Date();
            earliest.setSeconds(0, 0);
            earliest.setMinutes(earliest.getMinutes() + 1);
            publishAtInput.min = localDateTimeValue(earliest);
        };
        updateScheduleMinimum();
        publishButton.addEventListener('click', () => {
            publishMenu.hidden = !publishMenu.hidden;
            publishButton.setAttribute('aria-expanded', String(!publishMenu.hidden));
            if (!publishMenu.hidden) {
                updateScheduleMinimum();
            }
        });
        publishMenu.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closePublishMenu();
                publishButton.focus();
            }
        });
        for (const button of [publishNowButton, saveDraftButton]) {
            if (button) {
                button.addEventListener('click', () => publishAtInput.removeAttribute('min'));
            }
        }
    }
    modeToggle.addEventListener('click', () => {
        const enabled = previewPanel.hidden;
        setPreviewMode(enabled);
        if (!enabled) body.focus();
    });
    body.addEventListener('invalid', () => setPreviewMode(false));
    const isInsideFencedCode = (source, lineStart) => {
        let fenceCharacter = '';
        let fenceLength = 0;
        for (const line of source.slice(0, lineStart).split('\n')) {
            const fence = line.match(/^ {0,3}(`{3,}|~{3,})(.*)$/);
            if (!fenceCharacter) {
                if (fence && (fence[1][0] !== '`' || !fence[2].includes('`'))) {
                    fenceCharacter = fence[1][0];
                    fenceLength = fence[1].length;
                }
            } else if (fence
                && fence[1][0] === fenceCharacter
                && fence[1].length >= fenceLength
                && fence[2].trim() === '') {
                fenceCharacter = '';
                fenceLength = 0;
            }
        }
        return fenceCharacter !== '';
    };
    body.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || event.isComposing || event.ctrlKey || event.altKey || event.metaKey) return;

        const source = body.value;
        const start = body.selectionStart ?? source.length;
        const end = body.selectionEnd ?? start;
        if (source.slice(start, end).includes('\n')) return;
        const lineStart = source.lastIndexOf('\n', start - 1) + 1;
        const lineEnd = source.indexOf('\n', start);
        const line = source.slice(lineStart, lineEnd < 0 ? source.length : lineEnd);
        if (isInsideFencedCode(source, lineStart)) return;

        let continuation = '';
        let content = '';
        let markerLength = 0;
        let match = line.match(/^([ \t]*)([-+*])([ \t]+)\[([ xX])\](?:[ \t]+(.*))?$/);
        if (match) {
            continuation = `${match[1]}${match[2]} [ ] `;
            content = match[5] || '';
            markerLength = line.length - content.length;
        } else if ((match = line.match(/^([ \t]*)(\d+)([.)])([ \t]+)(.*)$/))) {
            const number = Number(match[2]);
            if (!Number.isSafeInteger(number) || number >= Number.MAX_SAFE_INTEGER) return;
            continuation = `${match[1]}${number + 1}${match[3]}${match[4]}`;
            content = match[5];
            markerLength = line.length - content.length;
        } else if ((match = line.match(/^([ \t]*)([-+*])([ \t]+)(.*)$/))) {
            continuation = `${match[1]}${match[2]}${match[3]}`;
            content = match[4];
            markerLength = line.length - content.length;
        } else {
            return;
        }
        if (start < lineStart + markerLength) return;

        event.preventDefault();
        if (content.trim() === '') {
            const afterLine = lineEnd < 0 ? source.length : lineEnd;
            body.value = source.slice(0, lineStart) + source.slice(afterLine);
            body.setSelectionRange(lineStart, lineStart);
        } else {
            body.value = source.slice(0, start) + '\n' + continuation + source.slice(end);
            const caret = start + 1 + continuation.length;
            body.setSelectionRange(caret, caret);
        }
        updatePreview();
        saveDraft(true);
    });

    const saveDraft = (immediate = false, announce = true) => {
        const statusField = form.elements.namedItem('status');
        const scheduledAt = Number(scheduleStatus && scheduleStatus.dataset.scheduledAt || 0);
        const autosaveEligible = !isSubmitting && statusField.value === 'draft' && scheduledAt === 0;
        if (autosaveEligible) {
            autosaveDirty = true;
            if (autosaveInterval === null && typeof window.setInterval === 'function') {
                autosaveInterval = window.setInterval(autoSaveDraft, 120000);
            }
        }
        window.clearTimeout(saveTimer);
        const persist = () => {
            try {
                sessionStorage.setItem(key, JSON.stringify(values()));
                if (announce) {
                    status.textContent = autosaveEligible
                        ? 'Changes temporarily saved in this browser.'
                        : 'Temporarily stored in this browser; save the post to keep your changes.';
                }
            } catch (error) {
                if (announce) status.textContent = 'Local caching is not available in this browser.';
            }
        };
        if (immediate) {
            persist();
        } else {
            saveTimer = window.setTimeout(persist, 500);
        }
    };

    const mediaInput = document.getElementById('editor-attachments');
    const mediaList = document.getElementById('editor-media-list');
    const uploadProgress = document.getElementById('editor-upload-progress');
    const uploadProgressTrack = document.getElementById('editor-upload-progress-track');
    const uploadProgressBar = document.getElementById('editor-upload-progress-bar');
    const uploadProgressLabel = document.getElementById('editor-upload-progress-label');
    const mediaIdsField = form.elements.namedItem('editor_media_ids');
    const mediaDataField = form.elements.namedItem('editor_media_data');
    const tokenField = form.elements.namedItem('editor_token');
    let mediaEntries = [];
    let mediaUploadInProgress = false;
    let uploadProgressHideTimer = null;
    const autoSaveDraft = async () => {
        const statusField = form.elements.namedItem('status');
        const scheduledAt = Number(scheduleStatus && scheduleStatus.dataset.scheduledAt || 0);
        if (!autosaveDirty || autosaveInProgress || mediaUploadInProgress || statusField.value !== 'draft'
            || scheduledAt > 0 || !body.value.trim()) {
            return;
        }

        const snapshot = JSON.stringify(values());
        if (snapshot === lastAutosavedSnapshot) {
            autosaveDirty = false;
            if (autosaveInterval !== null) {
                window.clearInterval(autosaveInterval);
                autosaveInterval = null;
            }
            return;
        }

        status.textContent = 'Saving draft automatically…';
        const requestData = new FormData(form);
        requestData.set('action', 'autosave');
        requestData.set('status', 'draft');
        autosaveInProgress = true;
        try {
            const response = await fetch(window.location.href, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: requestData,
                credentials: 'same-origin'
            });
            if (response.redirected) {
                throw new Error('Your login may have expired. Reload the editor and try again.');
            }
            const responseText = await response.text();
            let result;
            try {
                result = JSON.parse(responseText);
            } catch (error) {
                if (response.status === 419) {
                    throw new Error('Your editor session expired. Reload the page before trying to save again.');
                }
                throw new Error('The server could not confirm the save. Your local recovery copy is still available.');
            }
            if (!result || typeof result !== 'object') {
                throw new Error('The server could not confirm the save. Your local recovery copy is still available.');
            }
            if (!response.ok) {
                throw new Error(typeof result.error === 'string' ? result.error : 'Automatic draft save failed.');
            }
            if (!Number.isSafeInteger(result.post_id) || result.post_id < 1) {
                throw new Error('Automatic draft save returned an invalid post ID.');
            }

            if (String(result.post_id) !== form.dataset.postId) {
                const previousKey = key;
                form.dataset.postId = String(result.post_id);
                window.history.replaceState(null, '', `/editor/${result.post_id}`);
                key = `inklet-editor:${form.dataset.userId}:${window.location.pathname}`;
                try {
                    const cachedDraft = sessionStorage.getItem(previousKey);
                    if (cachedDraft !== null) sessionStorage.setItem(key, cachedDraft);
                    sessionStorage.removeItem(previousKey);
                } catch (error) {
                    status.textContent = 'The draft was saved, but its local recovery copy could not be moved.';
                }
            }

            lastAutosavedSnapshot = snapshot;
            autosaveDirty = JSON.stringify(values()) !== snapshot;
            const savedAt = Number.isSafeInteger(result.updated_at) && result.updated_at > 0
                ? new Date(result.updated_at * 1000)
                : new Date();
            const savedLabel = savedAt.toLocaleTimeString([], {hour: '2-digit', minute: '2-digit'});
            const lastSaved = document.getElementById('editor-last-saved');
            if (lastSaved) {
                const timestamp = savedAt.toLocaleString('de-DE', {
                    day: '2-digit',
                    month: '2-digit',
                    year: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit'
                });
                lastSaved.textContent = `Last saved: ${timestamp}`;
            }
            if (!autosaveDirty) {
                window.clearTimeout(saveTimer);
                try {
                    sessionStorage.removeItem(key);
                    status.textContent = `Draft saved automatically at ${savedLabel}.`;
                } catch (error) {
                    status.textContent = 'Draft saved automatically; the local recovery copy could not be cleared.';
                }
                if (autosaveInterval !== null) {
                    window.clearInterval(autosaveInterval);
                    autosaveInterval = null;
                }
            } else {
                status.textContent = 'A draft version was saved; newer changes will be saved automatically.';
            }
        } catch (error) {
            status.textContent = `Automatic save failed: ${error.message}`;
        } finally {
            autosaveInProgress = false;
        }
    };
    const displayedMediaIds = new Set(
        mediaList ? [...mediaList.querySelectorAll('.editor-media-item')].map((item) => item.dataset.mediaId) : []
    );
    const syncMediaFields = () => {
        mediaIdsField.value = mediaEntries.map((item) => String(item.id)).join(',');
        mediaDataField.value = JSON.stringify(mediaEntries);
    };
    const setUploadProgress = (percent, message, converting = false) => {
        if (!uploadProgress || !uploadProgressTrack || !uploadProgressBar || !uploadProgressLabel) return;
        window.clearTimeout(uploadProgressHideTimer);
        uploadProgressHideTimer = null;
        uploadProgress.hidden = false;
        uploadProgress.classList.toggle('is-converting', converting);
        uploadProgressBar.style.width = `${percent}%`;
        if (converting) {
            uploadProgressTrack.removeAttribute('aria-valuenow');
        } else {
            uploadProgressTrack.setAttribute('aria-valuenow', String(Math.round(percent)));
        }
        uploadProgressLabel.textContent = message;
    };
    const finishUploadProgress = (message) => {
        if (!uploadProgress) return;
        setUploadProgress(100, message);
        uploadProgressHideTimer = window.setTimeout(() => {
            uploadProgress.hidden = true;
        }, 900);
    };
    const safeMediaEntry = (item) => {
        if (!item || !Number.isSafeInteger(Number(item.id)) || Number(item.id) < 1
            || typeof item.filename !== 'string'
            || !/^[a-f0-9]{64}\.(?:jpg|png|webp|gif|ogg)$/.test(item.filename)
            || !['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'audio/ogg', 'application/ogg'].includes(item.mime_type)) {
            return null;
        }
        return {...item, id: Number(item.id), url: `/media/${item.filename}`};
    };
    const createMediaItem = (source) => {
        const item = safeMediaEntry(source);
        if (!item || !mediaList || displayedMediaIds.has(String(item.id))) return;
        const article = document.createElement('article');
        article.className = 'editor-media-item';
        article.dataset.mediaId = String(item.id);
        article.dataset.mediaFilename = item.filename;
        const previewBox = document.createElement('div');
        previewBox.className = 'editor-media-preview';
        if (item.mime_type.startsWith('image/')) {
            const image = document.createElement('img');
            image.className = 'image-reveal';
            image.dataset.imageReveal = '';
            image.src = item.url;
            image.alt = typeof item.name === 'string' ? item.name : '';
            image.style.maxWidth = '16rem';
            image.style.maxHeight = '12rem';
            previewBox.appendChild(image);
        } else {
            const audio = document.createElement('audio');
            audio.controls = true;
            audio.src = item.url;
            previewBox.appendChild(audio);
        }
        const remove = document.createElement('button');
        remove.className = 'editor-media-delete-badge';
        remove.type = 'button';
        remove.dataset.mediaId = String(item.id);
        remove.setAttribute('aria-label', `Delete media ${item.name || item.filename}`);
        remove.title = 'Delete media';
        remove.innerHTML = '<svg aria-hidden="true" viewBox="0 0 448 512"><path fill="currentColor" d="M166.2-16c-13.3 0-25.3 8.3-30 20.8L120 48 24 48C10.7 48 0 58.7 0 72S10.7 96 24 96l400 0c13.3 0 24-10.7 24-24S437.3 48 424 48l-96 0-16.2-43.2C307.1-7.7 295.2-16 281.8-16L166.2-16zM32 144l0 304c0 35.3 28.7 64 64 64l256 0c35.3 0 64-28.7 64-64l0-304-48 0 0 304c0 8.8-7.2 16-16 16L96 464c-8.8 0-16-7.2-16-16l0-304-48 0zm160 72c0-13.3-10.7-24-24-24s-24 10.7-24 24l0 176c0 13.3 10.7 24 24 24s24-10.7 24-24l0-176zm112 0c0-13.3-10.7-24-24-24s-24 10.7-24 24l0 176c0 13.3 10.7 24 24 24s24-10.7 24-24l0-176z"/></svg>';
        previewBox.appendChild(remove);
        const link = document.createElement('a');
        link.className = 'editor-media-link';
        link.href = item.url;
        link.textContent = item.url;
        article.appendChild(previewBox);
        article.appendChild(link);
        mediaList.appendChild(article);
        displayedMediaIds.add(String(item.id));
    };
    const loadMediaEntries = () => {
        try {
            const parsed = mediaDataField.value ? JSON.parse(mediaDataField.value) : [];
            if (!Array.isArray(parsed)) throw new Error('Invalid media data.');
            mediaEntries = parsed.map(safeMediaEntry).filter(Boolean);
            mediaEntries.forEach(createMediaItem);
            syncMediaFields();
        } catch (error) {
            status.textContent = 'The saved media list could not be read.';
        }
    };
    const insertAtSelection = (text) => {
        const start = body.selectionStart ?? body.value.length;
        const end = body.selectionEnd ?? start;
        body.value = body.value.slice(0, start) + text + body.value.slice(end);
        const caret = start + text.length;
        body.focus();
        body.setSelectionRange(caret, caret);
        updatePreview();
        saveDraft(true);
    };
    const replaceMarker = (marker, text) => {
        const index = body.value.indexOf(marker);
        if (index < 0) return;
        const start = body.selectionStart ?? body.value.length;
        const end = body.selectionEnd ?? start;
        const source = body.value;
        body.value = source.slice(0, index) + text + source.slice(index + marker.length);
        const change = text.length - marker.length;
        const nextStart = start > index ? Math.max(index, start + change) : start;
        const nextEnd = end > index ? Math.max(index, end + change) : end;
        body.setSelectionRange(nextStart, nextEnd);
    };
    const removeMediaReference = (filename) => {
        if (!/^[a-f0-9]{64}\.(?:jpg|png|webp|gif|ogg)$/.test(filename)) return;
        const url = `/media/${filename}`;
        const escapedUrl = url.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        const imagePattern = new RegExp(`!\\[[^\\n]*?\\]\\(${escapedUrl}(?:\\s+=[^)]+)?\\)`, 'g');
        const audio = `<audio controls src="${url}"></audio>`;
        const cleanBefore = (value) => value.replace(imagePattern, '').split(audio).join('');
        const start = body.selectionStart ?? body.value.length;
        const end = body.selectionEnd ?? start;
        const nextStart = cleanBefore(body.value.slice(0, start)).length;
        const nextEnd = cleanBefore(body.value.slice(0, end)).length;
        body.value = cleanBefore(body.value);
        body.setSelectionRange(nextStart, nextEnd);
        updatePreview();
        saveDraft(true);
    };
    const uploadFile = async (file, marker) => {
        const data = new FormData();
        data.append('_csrf', form.elements.namedItem('_csrf').value);
        data.append('editor_token', tokenField.value);
        data.append('post_id', form.dataset.postId || '0');
        data.append('attachment', file);
        const converting = /\.(?:jpe?g|png|gif)$/i.test(file.name)
            || /^image\/(?:jpeg|png|gif)$/.test(file.type || '');
        setUploadProgress(0, `Uploading ${file.name}…`);
        const result = await new Promise((resolve, reject) => {
            const request = new XMLHttpRequest();
            request.open('POST', '/editor/media/upload');
            request.upload.addEventListener('progress', (event) => {
                if (!event.lengthComputable || event.total <= 0) return;
                const percent = Math.min(80, (event.loaded / event.total) * 80);
                setUploadProgress(percent, `Uploading ${file.name}…`);
            });
            request.upload.addEventListener('load', () => {
                if (converting) {
                    setUploadProgress(85, `Converting ${file.name} to WebP…`, true);
                } else {
                    setUploadProgress(85, `Processing ${file.name}…`, true);
                }
            });
            request.addEventListener('load', () => {
                let response;
                try {
                    response = JSON.parse(request.responseText);
                } catch (error) {
                    reject(new Error('The media upload did not return a valid response.'));
                    return;
                }
                if (!response || typeof response !== 'object') {
                    reject(new Error('The media upload did not return a valid response.'));
                    return;
                }
                if (request.status < 200 || request.status >= 300) {
                    reject(new Error(response.error || 'The media upload failed.'));
                    return;
                }
                resolve(response);
            });
            request.addEventListener('error', () => reject(new Error('The media upload failed. Check your connection and try again.')));
            request.addEventListener('abort', () => reject(new Error('The media upload was cancelled.')));
            request.send(data);
        });
        const item = safeMediaEntry(result.media);
        if (!item) throw new Error('The uploaded media could not be verified.');
        mediaEntries.push(item);
        syncMediaFields();
        createMediaItem(item);
        const insertion = item.mime_type.startsWith('image/')
            ? `![Media](${item.url})`
            : `\n\n<audio controls src="${item.url}"></audio>\n\n`;
        replaceMarker(marker, insertion);
        status.textContent = item.conversion_warning
            || (item.converted ? 'Image converted to WebP and ready to use.' : 'Media uploaded and ready to use.');
        updatePreview();
        saveDraft(true, false);
    };
    if (mediaInput && mediaList) {
        loadMediaEntries();
        mediaInput.addEventListener('change', async () => {
            const files = mediaInput.files ? [...mediaInput.files] : [];
            if (files.length === 0) return;
            if (displayedMediaIds.size + files.length > 4) {
                status.textContent = 'A maximum of four media attachments is permitted per post.';
                mediaInput.value = '';
                return;
            }
            const markers = files.map(() => `<!--inklet-media-pending:${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}-->`);
            insertAtSelection(markers.join(''));
            mediaUploadInProgress = true;
            mediaInput.disabled = true;
            let uploadErrors = 0;
            for (let index = 0; index < files.length; index++) {
                try {
                    await uploadFile(files[index], markers[index]);
                } catch (error) {
                    uploadErrors++;
                    replaceMarker(markers[index], '');
                    status.textContent = error.message;
                    updatePreview();
                    saveDraft(true);
                }
            }
            finishUploadProgress(uploadErrors ? 'Upload finished with errors' : 'Upload complete');
            mediaUploadInProgress = false;
            mediaInput.disabled = false;
            mediaInput.value = '';
        });
        mediaList.addEventListener('click', async (event) => {
            const button = event.target.closest('.editor-media-delete-badge');
            if (!button || !window.confirm('Delete this media immediately? This cannot be undone.')) return;
            const article = button.closest('.editor-media-item');
            const mediaId = Number(button.dataset.mediaId);
            const filename = article && article.dataset.mediaFilename;
            if (!Number.isSafeInteger(mediaId) || mediaId < 1 || typeof filename !== 'string') {
                status.textContent = 'The selected media could not be verified.';
                return;
            }
            button.disabled = true;
            const data = new FormData();
            data.append('_csrf', form.elements.namedItem('_csrf').value);
            data.append('editor_token', tokenField.value);
            data.append('post_id', form.dataset.postId || '0');
            data.append('media_id', String(mediaId));
            try {
                const response = await fetch('/editor/media/delete', {
                    method: 'POST',
                    body: data,
                    credentials: 'same-origin'
                });
                let result;
                try {
                    result = await response.json();
                } catch (error) {
                    throw new Error('The media deletion did not return a valid response.');
                }
                if (!response.ok) throw new Error(result.error || 'The media could not be deleted.');
                removeMediaReference(filename);
                article.remove();
                displayedMediaIds.delete(String(mediaId));
                mediaEntries = mediaEntries.filter((item) => item.id !== mediaId);
                syncMediaFields();
                if (typeof result.last_saved === 'string') {
                    const lastSaved = document.getElementById('editor-last-saved');
                    if (lastSaved) lastSaved.textContent = `Last saved: ${result.last_saved}`;
                }
                status.textContent = 'Media deleted.';
            } catch (error) {
                button.disabled = false;
                status.textContent = error.message;
            }
        });
    }

    const gifMenu = document.getElementById('editor-gif-options');
    const gifSummary = document.getElementById('editor-gif-summary');
    const gifSearch = document.getElementById('editor-gif-search');
    const gifHeading = document.getElementById('editor-gif-heading');
    const gifStatus = document.getElementById('editor-gif-status');
    const gifResults = document.getElementById('editor-gif-results');
    const gifMore = document.getElementById('editor-gif-more');
    const gifTypeButtons = [
        document.getElementById('editor-gif-tab-gifs'),
        document.getElementById('editor-gif-tab-stickers')
    ].filter(Boolean);
    if (gifMenu && gifSummary && gifSearch && gifHeading && gifStatus && gifResults && gifMore
        && gifMenu.dataset.apiKey && gifTypeButtons.length === 2) {
        const apiKey = gifMenu.dataset.apiKey;
        const resultsPerPage = 24;
        let mediaType = 'gifs';
        let gifSearchSequence = 0;
        let gifSearchTimer = null;
        let gifInsertionSelection = null;
        let gifPage = 1;
        let hasLoadedGifs = false;
        gifSummary.addEventListener('click', () => {
            gifInsertionSelection = {
                start: body.selectionStart ?? body.value.length,
                end: body.selectionEnd ?? body.value.length
            };
        });
        gifMenu.addEventListener('toggle', () => {
            if (gifMenu.open) {
                gifSearch.focus();
                if (!hasLoadedGifs) {
                    const sequence = ++gifSearchSequence;
                    loadGifs(1, false, sequence);
                }
            }
        });
        const isHttpsUrl = (url) => typeof url === 'string'
            && url.startsWith('https://')
            && !/[\u0000-\u0020]/.test(url);
        const fileUrl = (file, sizes, formats) => {
            for (const size of sizes) {
                for (const format of formats) {
                    const url = file && file[size] && file[size][format] && file[size][format].url;
                    if (isHttpsUrl(url)) return url;
                }
            }
            return null;
        };
        const appendGifResults = (items) => items.forEach((item) => {
            const file = item && item.file;
            if (!file || typeof file !== 'object') return;
            const formats = mediaType === 'stickers' ? ['webp', 'png', 'gif'] : ['gif', 'webp'];
            const url = fileUrl(file, ['md', 'hd', 'sm', 'xs'], formats);
            const previewUrl = fileUrl(file, ['xs', 'sm', 'md', 'hd'], ['webp', 'gif', 'png']);
            if (!url || !previewUrl) return;
            const button = document.createElement('button');
            button.className = 'editor-gif-result';
            button.type = 'button';
            const label = mediaType === 'stickers' ? 'sticker' : 'GIF';
            const title = typeof item.title === 'string' ? item.title : '';
            button.title = `Insert ${label}${title ? `: ${title}` : ''} from KLIPY`;
            button.setAttribute('aria-label', `Insert ${label}`);
            const image = document.createElement('img');
            image.className = 'image-reveal';
            image.dataset.imageReveal = '';
            image.src = previewUrl;
            image.alt = title || `${label} preview`;
            image.loading = 'lazy';
            image.referrerPolicy = 'no-referrer';
            button.appendChild(image);
            button.addEventListener('click', () => {
                if (gifInsertionSelection) {
                    body.setSelectionRange(gifInsertionSelection.start, gifInsertionSelection.end);
                }
                insertAtSelection(`![${label === 'sticker' ? 'Sticker' : 'GIF'}](${url})`);
                gifInsertionSelection = null;
                gifMenu.open = false;
                gifStatus.textContent = `${label === 'sticker' ? 'Sticker' : 'GIF'} inserted into the post.`;
            });
            gifResults.appendChild(button);
        });
        const loadGifs = async (page, append, sequence) => {
            const query = gifSearch.value.trim();
            const typeName = mediaType === 'stickers' ? 'Stickers' : 'GIFs';
            const endpoint = query ? 'search' : 'trending';
            const parameters = new URLSearchParams({
                page: String(page),
                per_page: String(resultsPerPage),
                locale: 'de'
            });
            if (query) parameters.set('q', query);
            const endpointUrl = `https://api.klipy.com/api/v1/${encodeURIComponent(apiKey)}/${mediaType}/${endpoint}?${parameters.toString()}`;
            gifHeading.textContent = `${query ? 'Search' : 'Trending'} ${typeName}`;
            gifMore.disabled = true;
            gifStatus.textContent = query ? `Searching KLIPY ${typeName.toLowerCase()}…` : `Loading trending ${typeName.toLowerCase()}…`;
            try {
                const response = await fetch(endpointUrl, {
                    referrerPolicy: 'no-referrer'
                });
                let result;
                try {
                    result = await response.json();
                } catch (error) {
                    throw new Error('KLIPY returned an invalid response.');
                }
                if (sequence !== gifSearchSequence) return;
                if (!response.ok || !result || result.result !== true) {
                    throw new Error(`KLIPY ${endpoint} failed. Check the API key and network connection.`);
                }
                const items = result.data && Array.isArray(result.data.data) ? result.data.data : null;
                if (!items) throw new Error('KLIPY returned an invalid media list.');
                if (!append) gifResults.replaceChildren();
                appendGifResults(items);
                gifPage = page;
                hasLoadedGifs = true;
                gifMore.hidden = items.length < resultsPerPage;
                gifStatus.textContent = items.length === 0 && !append
                    ? `No ${typeName.toLowerCase()} found.`
                    : `Select a ${mediaType === 'stickers' ? 'sticker' : 'GIF'} to insert it into your post.`;
            } catch (error) {
                if (sequence === gifSearchSequence) {
                    gifStatus.textContent = error.message;
                    gifMore.hidden = true;
                    hasLoadedGifs = false;
                }
            } finally {
                if (sequence === gifSearchSequence) gifMore.disabled = false;
            }
        };
        gifTypeButtons.forEach((button) => button.addEventListener('click', () => {
            const selectedType = button.dataset.gifType;
            if (!['gifs', 'stickers'].includes(selectedType) || selectedType === mediaType) return;
            mediaType = selectedType;
            gifSearch.placeholder = 'Search KLIPY';
            gifTypeButtons.forEach((tab) => tab.setAttribute('aria-pressed', String(tab === button)));
            gifResults.replaceChildren();
            gifMore.hidden = true;
            hasLoadedGifs = false;
            const sequence = ++gifSearchSequence;
            loadGifs(1, false, sequence);
        }));
        gifSearch.addEventListener('input', () => {
            window.clearTimeout(gifSearchTimer);
            const sequence = ++gifSearchSequence;
            const query = gifSearch.value.trim();
            gifResults.replaceChildren();
            gifMore.hidden = true;
            gifMore.disabled = false;
            hasLoadedGifs = false;
            gifStatus.textContent = query ? `Searching KLIPY ${mediaType}…` : `Loading trending ${mediaType}…`;
            gifSearchTimer = window.setTimeout(() => loadGifs(1, false, sequence), 300);
        });
        gifMore.addEventListener('click', () => {
            if (gifMore.disabled || gifMore.hidden) return;
            const sequence = ++gifSearchSequence;
            loadGifs(gifPage + 1, true, sequence);
        });
    }

    try {
        const pending = sessionStorage.getItem(pendingKey);
        if (form.dataset.saved === '1' && pending) {
            const saved = sessionStorage.getItem(pending);
            if (saved && matchesSavedContent(JSON.parse(saved))) sessionStorage.removeItem(pending);
            sessionStorage.removeItem(pendingKey);
        }
        const stored = sessionStorage.getItem(key);
        if (stored) {
            const draft = JSON.parse(stored);
            if (matchesCurrent(draft)) {
                sessionStorage.removeItem(key);
            } else {
                if (localDraftNotice) localDraftNotice.hidden = false;
                else restoreButton.hidden = false;
                restoreButton.addEventListener('click', () => {
                    setValues(draft);
                    loadMediaEntries();
                    updateTagButtons();
                    if (localDraftNotice) localDraftNotice.hidden = true;
                    else restoreButton.hidden = true;
                    updatePreview();
                    saveDraft();
                }, {once: true});
            }
        }
    } catch (error) {
        status.textContent = 'The saved local draft could not be read.';
    }

    if (dismissLocalDraftButton) {
        dismissLocalDraftButton.addEventListener('click', () => {
            try {
                sessionStorage.removeItem(key);
                if (localDraftNotice) localDraftNotice.hidden = true;
            } catch (error) {
                status.textContent = 'The local draft could not be dismissed.';
            }
        });
    }

    form.addEventListener('input', () => {
        updatePreview();
        saveDraft();
    });
    form.addEventListener('submit', (event) => {
        if (mediaUploadInProgress) {
            event.preventDefault();
            status.textContent = 'Wait for media uploads to finish before saving the post.';
            return;
        }
        const action = event.submitter ? event.submitter.value : '';
        if (action === 'schedule') {
            const scheduledTime = new Date(publishAtInput.value).getTime();
            if (!publishAtInput.value || !Number.isFinite(scheduledTime) || scheduledTime <= Date.now()) {
                event.preventDefault();
                status.textContent = 'Choose a date and time in the future to schedule this post.';
                publishMenu.hidden = false;
                publishButton.setAttribute('aria-expanded', 'true');
                publishAtInput.focus();
                return;
            }
            publishTimezoneInput.value = localTimeZone();
        }
        if (action === 'draft' || action === 'schedule') {
            form.elements.namedItem('status').value = 'draft';
        } else if (action === 'published') {
            form.elements.namedItem('status').value = 'published';
        }
        isSubmitting = true;
        if (autosaveInterval !== null) {
            window.clearInterval(autosaveInterval);
            autosaveInterval = null;
        }
        saveDraft(true);
        try {
            sessionStorage.setItem(pendingKey, key);
        } catch (error) {
            status.textContent = 'Local caching is not available in this browser.';
        }
    });
    setPreviewMode(false);
})();
