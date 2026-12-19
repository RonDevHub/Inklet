const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function createEditor(options = {}) {
    const listeners = new Map();
    const element = (id) => ({
        id, hidden: false, value: '', dataset: {}, attributes: {}, textContent: '', innerHTML: '', children: [], style: {},
        classList: {
            values: new Set(),
            add(name) { this.values.add(name); },
            remove(name) { this.values.delete(name); },
            contains(name) { return this.values.has(name); },
            toggle(name, force) {
                if (force === undefined) force = !this.values.has(name);
                if (force) this.values.add(name);
                else this.values.delete(name);
                return force;
            }
        },
        eventHandlers: {},
        addEventListener(type, callback) {
            listeners.set(`${id}:${type}`, callback);
            this.eventHandlers[type] = callback;
        },
        getAttribute(name) { return this.attributes[name] ?? null; },
        setAttribute(name, value) { this.attributes[name] = value; },
        removeAttribute(name) { delete this.attributes[name]; },
        setSelectionRange(start, end) { this.selectionStart = start; this.selectionEnd = end; },
        focus() { this.focused = true; },
        appendChild(child) { child.parentElement = this; this.children.push(child); return child; },
        contains(target) {
            let current = target;
            while (current) {
                if (current === this) return true;
                current = current.parentElement;
            }
            return false;
        },
        replaceChildren(...children) {
            this.children.forEach((child) => { child.parentElement = null; });
            this.children = [];
            children.forEach((child) => this.appendChild(child));
        },
        remove() {
            if (this.parentElement) this.parentElement.children = this.parentElement.children.filter((child) => child !== this);
        },
        querySelectorAll(selector) {
            const matches = [];
            const visit = (item) => item.children.forEach((child) => {
                if (selector === '.editor-media-item' && child.className === 'editor-media-item') matches.push(child);
                visit(child);
            });
            visit(this);
            return matches;
        },
        closest(selector) {
            let current = this;
            while (current) {
                if (selector === '.editor-media-delete-badge' && current.className === selector.slice(1)) return current;
                if (selector === '.editor-media-item' && current.className === selector.slice(1)) return current;
                current = current.parentElement;
            }
            return null;
        }
    });
    const fields = Object.fromEntries([
        'title', 'excerpt', 'tags', 'body_markdown', 'status', '_csrf',
        'editor_media_ids', 'editor_media_data', 'editor_token'
    ].map((name) => [name, element(name)]));
    const form = element('editor-form');
    form.dataset.userId = '1';
    form.dataset.postId = String(options.postId || 0);
    form.elements = {namedItem: (name) => fields[name]};
    const tag = element('tag');
    tag.dataset.tag = 'Gedanken';
    const editor = element('writing-editor');
    editor.querySelectorAll = (selector) => selector === '.editor-tag' ? [tag] : (options.toolbarMenus || []);
    const panel = element('preview-panel');
    panel.hidden = true;
    const mediaInput = element('editor-attachments');
    mediaInput.files = [];
    const mediaList = element('editor-media-list');
    const elements = {
        'editor-form': form, 'editor-body': fields.body_markdown,
        'editor-preview': element('editor-preview'), 'editor-status': element('editor-status'),
        'restore-draft': element('restore-draft'), 'editor-mode-toggle': element('editor-mode-toggle'),
        'editor-local-draft-notice': element('editor-local-draft-notice'),
        'dismiss-local-draft': element('dismiss-local-draft'),
        'editor-mode-icon-write': element('editor-mode-icon-write'),
        'editor-mode-icon-preview': element('editor-mode-icon-preview'),
        'preview-panel': panel, 'editor-grid': element('editor-grid'),
        'editor-writing-panel': element('editor-writing-panel'),
        'editor-word-count-value': element('editor-word-count-value'),
        'writing-editor': editor, 'editor-theme-toggle': element('editor-theme-toggle'),
        'editor-theme-icon-light': element('editor-theme-icon-light'),
        'editor-theme-icon-dark': element('editor-theme-icon-dark'),
        'editor-attachments': mediaInput,
        'editor-media-list': mediaList,
        'editor-toolbar': element('editor-toolbar'),
        'editor-toolbar-toggle': element('editor-toolbar-toggle'),
        'editor-upload-progress': element('editor-upload-progress'),
        'editor-upload-progress-track': element('editor-upload-progress-track'),
        'editor-upload-progress-bar': element('editor-upload-progress-bar'),
        'editor-upload-progress-label': element('editor-upload-progress-label'),
        'editor-save-draft': element('editor-save-draft'),
        'editor-last-saved': element('editor-last-saved'),
        'editor-publish': element('editor-publish'),
        'editor-publish-menu': element('editor-publish-menu'),
        'editor-publish-at': element('editor-publish-at'),
        'editor-publish-timezone': element('editor-publish-timezone'),
        'editor-publish-now': element('editor-publish-now'),
        'editor-schedule-status': element('editor-schedule-status'),
        'editor-gif-options': element('editor-gif-options'),
        'editor-gif-summary': element('editor-gif-summary'),
        'editor-gif-search': element('editor-gif-search'),
        'editor-gif-heading': element('editor-gif-heading'),
        'editor-gif-tab-gifs': element('editor-gif-tab-gifs'),
        'editor-gif-tab-stickers': element('editor-gif-tab-stickers'),
        'editor-gif-status': element('editor-gif-status'),
        'editor-gif-results': element('editor-gif-results'),
        'editor-gif-more': element('editor-gif-more')
    };
    elements['editor-gif-options'].dataset.apiKey = options.klipyApiKey || 'klipy-test-key';
    elements['editor-gif-tab-gifs'].dataset.gifType = 'gifs';
    elements['editor-gif-tab-stickers'].dataset.gifType = 'stickers';
    elements['editor-mode-icon-preview'].attributes.hidden = '';
    elements['editor-theme-icon-dark'].attributes.hidden = '';
    elements['editor-publish-menu'].hidden = true;
    elements['editor-gif-options'].open = false;
    elements['editor-local-draft-notice'].hidden = true;
    const timers = new Map();
    const intervals = new Map();
    let timerId = 0;
    let intervalId = 0;
    const requests = [];
    const xhrRequests = [];
    class MockXHR {
        constructor() {
            this.listeners = new Map();
            this.upload = {
                listeners: new Map(),
                addEventListener: (type, callback) => this.upload.listeners.set(type, callback),
                emit: (type, event = {}) => this.upload.listeners.get(type)?.(event)
            };
            xhrRequests.push(this);
        }
        addEventListener(type, callback) { this.listeners.set(type, callback); }
        open(method, url) { this.method = method; this.url = url; }
        send(body) { this.body = body; }
        emit(type) { this.listeners.get(type)?.(); }
        respond(status, response) {
            this.status = status;
            this.responseText = JSON.stringify(response);
            this.emit('load');
        }
    }
    const storage = new Map(options.theme ? [['inklet-editor-theme', options.theme]] : []);
    const cached = new Map(options.cached || []);
    if (options.saved) form.dataset.saved = '1';
    Object.assign(fields.tags, {value: options.tags || ''});
    fields.body_markdown.value = options.body || '';
    fields.body_markdown.selectionStart = options.selectionStart ?? fields.body_markdown.value.length;
    fields.body_markdown.selectionEnd = options.selectionEnd ?? fields.body_markdown.selectionStart;
    fields.status.value = options.status || '';
    const location = {pathname: options.path || '/editor', href: `https://inklet.example${options.path || '/editor'}`};
    const historyCalls = [];
    class MockFormData {
        constructor(sourceForm) {
            this.values = sourceForm ? Object.entries(fields).map(([name, field]) => [name, field.value]) : [];
        }
        append(name, value) { this.values.push([name, value]); }
        set(name, value) {
            const existing = this.values.find((entry) => entry[0] === name);
            if (existing) existing[1] = value;
            else this.values.push([name, value]);
        }
    }
    const context = {
        document: {
            getElementById: (id) => elements[id],
            createElement: (tagName) => element(tagName),
            addEventListener: (type, callback) => listeners.set(`document:${type}`, callback)
        },
        window: {
            location,
            history: {
                replaceState: (state, title, url) => {
                    historyCalls.push(url);
                    location.pathname = url;
                    location.href = `https://inklet.example${url}`;
                }
            },
            clearTimeout: (id) => timers.delete(id),
            setTimeout: (callback, delay) => { timers.set(++timerId, {callback, delay}); return timerId; },
            clearInterval: (id) => intervals.delete(id),
            setInterval: (callback, delay) => { intervals.set(++intervalId, {callback, delay}); return intervalId; },
            confirm: () => true,
            matchMedia: () => ({matches: options.mobile === true})
        },
        sessionStorage: {
            getItem: (key) => cached.get(key) || null,
            setItem: (key, value) => cached.set(key, value),
            removeItem: (key) => cached.delete(key)
        },
        localStorage: {getItem: (key) => storage.get(key), setItem: (key, value) => storage.set(key, value)},
        URLSearchParams,
        FormData: MockFormData,
        XMLHttpRequest: MockXHR,
        fetch: (url, request) => new Promise((resolve) => requests.push({url, request, resolve}))
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '..', 'public', 'assets', 'js', 'editor.js'), 'utf8'), context);
    return {listeners, fields, elements, timers, intervals, requests, xhrRequests, storage, cached, tag, form, location, historyCalls};
}

test('mobile editor starts with tools collapsed and can reveal them on demand', () => {
    const {elements} = createEditor({mobile: true});
    const toolbar = elements['editor-toolbar'];
    const toggle = elements['editor-toolbar-toggle'];

    assert.equal(toolbar.classList.contains('is-collapsed'), true);
    assert.equal(toggle.attributes['aria-expanded'], 'false');
    toggle.eventHandlers.click();
    assert.equal(toolbar.classList.contains('is-collapsed'), false);
    assert.equal(toggle.attributes['aria-expanded'], 'true');
    toggle.eventHandlers.click();
    assert.equal(toolbar.classList.contains('is-collapsed'), true);
    assert.equal(toggle.attributes['aria-expanded'], 'false');
});

test('local draft recovery can be dismissed without restoring it', () => {
    const key = 'inklet-editor:1:/editor';
    const draft = {
        title: 'Recovered title',
        excerpt: '',
        tags: '',
        body_markdown: 'Recovered writing',
        status: 'draft',
        editor_media_ids: '',
        editor_media_data: '',
        editor_token: ''
    };
    const {elements, cached} = createEditor({cached: [[key, JSON.stringify(draft)]]});
    const notice = elements['editor-local-draft-notice'];

    assert.equal(notice.hidden, false);
    elements['dismiss-local-draft'].eventHandlers.click();
    assert.equal(notice.hidden, true);
    assert.equal(cached.has(key), false);
});

test('writing and preview modes replace each other and ignore stale responses', async () => {
    const {listeners, fields, elements, timers, requests} = createEditor({body: 'first'});
    assert.equal(timers.size, 0);
    assert.equal(elements['editor-mode-icon-write'].attributes.hidden, undefined);
    assert.equal(elements['editor-mode-icon-preview'].attributes.hidden, '');
    listeners.get('editor-mode-toggle:click')();
    assert.equal(fields.body_markdown.hidden, true);
    assert.equal(elements['preview-panel'].hidden, false);
    assert.equal(elements['editor-mode-icon-write'].attributes.hidden, '');
    assert.equal(elements['editor-mode-icon-preview'].attributes.hidden, undefined);
    assert.equal(elements['editor-mode-toggle'].attributes['aria-pressed'], 'true');
    assert.equal(elements['editor-mode-toggle'].attributes['aria-label'], 'Switch to writing mode');
    const runPreview = () => {
        const [id, timer] = [...timers.entries()].find(([, entry]) => entry.delay === 300);
        timers.delete(id);
        timer.callback();
    };
    runPreview();
    listeners.get('editor-mode-toggle:click')();
    assert.equal(fields.body_markdown.hidden, false);
    assert.equal(fields.body_markdown.focused, true);
    assert.equal(elements['preview-panel'].hidden, true);
    fields.body_markdown.value = 'updated';
    listeners.get('editor-form:input')();
    requests[0].resolve({ok: true, json: async () => ({html: 'stale', word_count: 1})});
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(elements['editor-preview'].innerHTML, '');
    listeners.get('editor-mode-toggle:click')();
    runPreview();
    assert.equal(new URLSearchParams(requests[1].request.body).get('body_markdown'), 'updated');
    requests[1].resolve({ok: true, json: async () => ({html: '<p>updated</p>', word_count: 1})});
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(elements['editor-preview'].innerHTML, '<p>updated</p>');
    listeners.get('body_markdown:invalid')();
    assert.equal(fields.body_markdown.hidden, false);
    assert.equal(elements['preview-panel'].hidden, true);
});

test('theme toggle persists the choice and existing tags can be selected', () => {
    const {listeners, elements, fields, storage, tag} = createEditor({theme: 'dark'});
    assert.equal(elements['writing-editor'].dataset.theme, 'dark');
    assert.equal(elements['editor-theme-toggle'].attributes['aria-pressed'], 'true');
    assert.equal(elements['editor-theme-icon-dark'].attributes.hidden, undefined);
    assert.equal(elements['editor-theme-icon-light'].attributes.hidden, '');
    assert.equal(elements['editor-theme-toggle'].attributes['aria-label'], 'Switch to light editor theme');
    listeners.get('editor-theme-toggle:click')();
    assert.equal(elements['writing-editor'].dataset.theme, 'light');
    assert.equal(storage.get('inklet-editor-theme'), 'light');
    assert.equal(elements['editor-theme-icon-light'].attributes.hidden, undefined);
    assert.equal(elements['editor-theme-icon-dark'].attributes.hidden, '');
    listeners.get('editor-theme-toggle:click')();
    assert.equal(storage.get('inklet-editor-theme'), 'dark');
    listeners.get('tag:click')();
    assert.equal(fields.tags.value, 'Gedanken');
    assert.equal(tag.attributes['aria-pressed'], 'true');
    listeners.get('tag:click')();
    assert.equal(fields.tags.value, '');
});

test('Enter continues bullet, numbered, and task lists and exits an empty item', () => {
    for (const [body, expected] of [
        ['- first', '- first\n- '],
        ['1. first', '1. first\n2. '],
        ['- [ ] first', '- [ ] first\n- [ ] '],
        ['- [x] first', '- [x] first\n- [ ] ']
    ]) {
        const {listeners, fields} = createEditor({body});
        let prevented = false;
        listeners.get('body_markdown:keydown')({
            key: 'Enter',
            preventDefault() { prevented = true; }
        });
        assert.equal(prevented, true);
        assert.equal(fields.body_markdown.value, expected);
        assert.equal(fields.body_markdown.selectionStart, expected.length);
    }

    const {listeners, fields} = createEditor({body: '- first\n- '});
    let prevented = false;
    listeners.get('body_markdown:keydown')({
        key: 'Enter',
        preventDefault() { prevented = true; }
    });
    assert.equal(prevented, true);
    assert.equal(fields.body_markdown.value, '- first\n');
    prevented = false;
    listeners.get('body_markdown:keydown')({
        key: 'Enter',
        preventDefault() { prevented = true; }
    });
    assert.equal(prevented, false);
});

test('Enter does not continue list markers inside fenced code', () => {
    const body = '```md\n- example';
    const {listeners, fields} = createEditor({body});
    let prevented = false;
    listeners.get('body_markdown:keydown')({
        key: 'Enter',
        preventDefault() { prevented = true; }
    });
    assert.equal(prevented, false);
    assert.equal(fields.body_markdown.value, body);
});

test('word count updates after typing without rendering a hidden preview', async () => {
    const {listeners, fields, elements, timers, requests} = createEditor({body: 'One'});
    fields.body_markdown.value = 'One **two** three';
    listeners.get('editor-form:input')();
    const [timerId, timer] = [...timers.entries()].find(([, item]) => item.delay === 300);
    timers.delete(timerId);
    const pending = timer.callback();
    assert.equal(requests.length, 1);
    const requestBody = new URLSearchParams(requests[0].request.body);
    assert.equal(requests[0].url, '/editor/preview');
    assert.equal(requestBody.get('body_markdown'), 'One **two** three');
    assert.equal(requestBody.get('word_count_only'), '1');
    requests[0].resolve({ok: true, json: async () => ({word_count: 3})});
    await pending;
    assert.equal(elements['editor-word-count-value'].textContent, '3');
});

test('publish options open and reject a past schedule before form submission', () => {
    const {listeners, fields, elements} = createEditor();
    listeners.get('editor-publish:click')();
    assert.equal(elements['editor-publish-menu'].hidden, false);
    assert.equal(elements['editor-publish'].attributes['aria-expanded'], 'true');
    assert.equal(elements['editor-publish-at'].focused, undefined);

    elements['editor-publish-at'].value = '2000-01-01T12:00';
    let prevented = false;
    listeners.get('editor-form:submit')({
        preventDefault() { prevented = true; },
        submitter: {value: 'schedule'}
    });

    assert.equal(prevented, true);
    assert.match(elements['editor-status'].textContent, /in the future/);

    const future = new Date(Date.now() + 60 * 60 * 1000);
    const localFuture = new Date(future.getTime() - future.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
    elements['editor-publish-at'].value = localFuture;
    prevented = false;
    listeners.get('editor-form:submit')({
        preventDefault() { prevented = true; },
        submitter: {value: 'schedule'}
    });
    assert.equal(prevented, false);
    assert.equal(fields.status.value, 'draft');
    assert.notEqual(elements['editor-publish-timezone'].value, '');
});

test('editor menus close only when a click falls outside each menu', () => {
    const panelChild = {};
    const details = {
        open: true,
        contains(target) { return target === panelChild; }
    };
    const {listeners, elements} = createEditor({toolbarMenus: [details]});
    const clickOutside = listeners.get('document:click');

    clickOutside({target: panelChild});
    assert.equal(details.open, true);

    const publishMenu = elements['editor-publish-menu'];
    const publishButton = elements['editor-publish'];
    publishMenu.hidden = false;
    publishButton.setAttribute('aria-expanded', 'true');
    const insidePublishMenu = {parentElement: publishMenu};

    clickOutside({target: insidePublishMenu});
    assert.equal(publishMenu.hidden, false);
    assert.equal(publishButton.attributes['aria-expanded'], 'true');
    assert.equal(details.open, false);

    details.open = true;
    clickOutside({target: {parentElement: null}});
    assert.equal(details.open, false);
    assert.equal(publishMenu.hidden, true);
    assert.equal(publishButton.attributes['aria-expanded'], 'false');
});

test('selected media uploads immediately and inserts its working link at the editor selection', async () => {
    const {listeners, fields, elements, xhrRequests} = createEditor({
        body: 'left|right', selectionStart: 4, selectionEnd: 5
    });
    const filename = `${'a'.repeat(64)}.webp`;
    elements['editor-attachments'].files = [{name: 'first.jpg', type: 'image/jpeg'}];
    const uploading = listeners.get('editor-attachments:change')();
    assert.match(fields.body_markdown.value, /<!--inklet-media-pending:/);
    assert.equal(xhrRequests[0].url, '/editor/media/upload');
    assert.equal(xhrRequests[0].method, 'POST');
    assert.equal(elements['editor-upload-progress'].hidden, false);
    xhrRequests[0].upload.emit('progress', {lengthComputable: true, loaded: 50, total: 100});
    assert.equal(elements['editor-upload-progress-track'].attributes['aria-valuenow'], '40');
    xhrRequests[0].upload.emit('load');
    assert.equal(elements['editor-upload-progress-label'].textContent, 'Converting first.jpg to WebP…');
    assert.equal(elements['editor-upload-progress-track'].attributes['aria-valuenow'], undefined);
    let prevented = false;
    listeners.get('editor-form:submit')({preventDefault() { prevented = true; }, submitter: {value: 'draft'}});
    assert.equal(prevented, true);
    xhrRequests[0].respond(200, {
        media: {id: 12, filename, mime_type: 'image/webp', size_bytes: 20, width: 10, height: 8, name: 'first.jpg', converted: true}
    });
    await uploading;
    assert.equal(fields.body_markdown.value, `left![Media](/media/${filename})right`);
    assert.equal(fields.editor_media_ids.value, '12');
    assert.equal(JSON.parse(fields.editor_media_data.value)[0].filename, filename);
    assert.equal(elements['editor-media-list'].children.length, 1);
    assert.equal(elements['editor-media-list'].children[0].children[1].textContent, `/media/${filename}`);
    assert.equal(elements['editor-attachments'].disabled, false);
    assert.equal(elements['editor-status'].textContent, 'Image converted to WebP and ready to use.');
    assert.equal(elements['editor-upload-progress-track'].attributes['aria-valuenow'], '100');
});

test('deleting uploaded media removes its link and local editor reference immediately', async () => {
    const {listeners, fields, elements, requests, xhrRequests} = createEditor({body: 'Intro '});
    const filename = `${'b'.repeat(64)}.png`;
    elements['editor-attachments'].files = [{name: 'image.png'}];
    const uploading = listeners.get('editor-attachments:change')();
    xhrRequests[0].respond(200, {
        media: {id: 21, filename, mime_type: 'image/png', size_bytes: 20, width: 10, height: 8, name: 'image.png'}
    });
    await uploading;
    const article = elements['editor-media-list'].children[0];
    const deleteButton = article.children[0].children[1];
    const deleting = listeners.get('editor-media-list:click')({target: deleteButton});
    assert.equal(requests[0].url, '/editor/media/delete');
    requests[0].resolve({ok: true, json: async () => ({deleted: true, media_id: 21})});
    await deleting;
    assert.equal(fields.body_markdown.value, 'Intro ');
    assert.equal(fields.editor_media_ids.value, '');
    assert.equal(elements['editor-media-list'].children.length, 0);
    assert.equal(elements['editor-status'].textContent, 'Media deleted.');
});

test('opening the KLIPY picker loads trending GIFs and paginates results', async () => {
    const {listeners, elements, requests} = createEditor();
    elements['editor-gif-options'].open = true;
    listeners.get('editor-gif-options:toggle')();
    assert.equal(requests.length, 1);
    const trendingUrl = new URL(requests[0].url);
    assert.equal(trendingUrl.origin, 'https://api.klipy.com');
    assert.equal(trendingUrl.pathname, '/api/v1/klipy-test-key/gifs/trending');
    assert.equal(trendingUrl.searchParams.get('page'), '1');
    assert.equal(trendingUrl.searchParams.get('per_page'), '24');
    assert.equal(trendingUrl.searchParams.get('locale'), 'de');
    assert.equal(requests[0].request.referrerPolicy, 'no-referrer');

    const item = {
        file: {
            md: {gif: {url: 'https://media.klipy.com/medium.gif'}},
            xs: {webp: {url: 'https://media.klipy.com/preview.webp'}}
        }
    };
    requests[0].resolve({
        ok: true,
        json: async () => ({result: true, data: {data: Array.from({length: 24}, () => item)}})
    });
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(elements['editor-gif-heading'].textContent, 'Trending GIFs');
    assert.equal(elements['editor-gif-results'].children.length, 24);
    assert.equal(elements['editor-gif-more'].hidden, false);

    elements['editor-gif-more'].eventHandlers.click();
    assert.equal(new URL(requests[1].url).searchParams.get('page'), '2');
});

test('searching KLIPY stickers inserts the exact media URL at the saved editor cursor', async () => {
    const {listeners, fields, elements, requests, timers} = createEditor({
        body: 'before|after', selectionStart: 6, selectionEnd: 6
    });
    listeners.get('editor-gif-summary:click')();
    elements['editor-gif-search'].value = 'happy cats';
    elements['editor-gif-tab-stickers'].eventHandlers.click();
    assert.equal(elements['editor-gif-search'].placeholder, 'Search KLIPY');
    assert.equal(requests.length, 1);
    const searchUrl = new URL(requests[0].url);
    assert.equal(searchUrl.pathname, '/api/v1/klipy-test-key/stickers/search');
    assert.equal(searchUrl.searchParams.get('q'), 'happy cats');
    requests[0].resolve({
        ok: true,
        json: async () => ({
            result: true,
            data: {
                data: [{
                    title: 'Party sticker',
                    file: {
                        hd: {webp: {url: 'https://media.klipy.com/sticker.webp'}},
                        xs: {png: {url: 'https://media.klipy.com/sticker-preview.png'}}
                    }
                }]
            }
        })
    });
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(elements['editor-gif-results'].children.length, 1);
    assert.equal(elements['editor-gif-results'].children[0].children[0].src, 'https://media.klipy.com/sticker-preview.png');
    assert.equal(elements['editor-gif-more'].hidden, true);
    assert.equal(elements['editor-gif-tab-stickers'].attributes['aria-pressed'], 'true');
    elements['editor-gif-results'].children[0].eventHandlers.click();
    assert.equal(fields.body_markdown.value, 'before![Sticker](https://media.klipy.com/sticker.webp)|after');
    assert.equal(elements['editor-gif-options'].open, false);
    assert.equal(elements['editor-gif-status'].textContent, 'Sticker inserted into the post.');
});

test('media conversion fallback warning is shown without being replaced by the local-save status', async () => {
    const {listeners, elements, xhrRequests} = createEditor();
    const filename = `${'c'.repeat(64)}.jpg`;
    elements['editor-attachments'].files = [{name: 'photo.jpg', type: 'image/jpeg'}];
    const uploading = listeners.get('editor-attachments:change')();
    xhrRequests[0].respond(200, {
        media: {
            id: 33, filename, mime_type: 'image/jpeg', size_bytes: 20,
            width: 10, height: 8, name: 'photo.jpg', converted: false,
            conversion_warning: 'WebP conversion is unavailable.'
        }
    });
    await uploading;
    assert.equal(elements['editor-status'].textContent, 'WebP conversion is unavailable.');
});

test('saved new draft is removed from the local cache after redirect', () => {
    const draftKey = 'inklet-editor:1:/editor';
    const pendingKey = 'inklet-editor-pending:1';
    const {cached} = createEditor({
        path: '/editor/7', saved: true, tags: 'A, B', body: 'Text', status: 'draft',
        cached: [
            [pendingKey, draftKey],
            [draftKey, JSON.stringify({title: '', excerpt: '', tags: 'B, A', body_markdown: 'Text', status: 'draft'})]
        ]
    });
    assert.equal(cached.has(draftKey), false);
    assert.equal(cached.has(pendingKey), false);
});

test('changed drafts autosave after two minutes, update last-saved time, and move new posts to their saved URL', async () => {
    const {listeners, fields, elements, intervals, requests, form, location, historyCalls} = createEditor({
        body: 'First version', status: 'draft'
    });
    fields.body_markdown.value = 'First version with a change';
    listeners.get('editor-form:input')();

    assert.equal(intervals.size, 1);
    const [intervalId, interval] = [...intervals.entries()][0];
    assert.equal(interval.delay, 120000);
    const saving = interval.callback();
    assert.equal(requests.length, 1);
    assert.equal(new URL(requests[0].url).pathname, '/editor');
    assert.equal(requests[0].request.method, 'POST');
    assert.equal(requests[0].request.headers.Accept, 'application/json');
    assert.deepEqual(requests[0].request.body.values.filter(([name]) => name === 'action'), [['action', 'autosave']]);
    assert.deepEqual(requests[0].request.body.values.filter(([name]) => name === 'status'), [['status', 'draft']]);

    requests[0].resolve({
        ok: true,
        text: async () => JSON.stringify({post_id: 42, updated_at: Math.floor(Date.now() / 1000)})
    });
    await saving;

    assert.equal(form.dataset.postId, '42');
    assert.equal(location.pathname, '/editor/42');
    assert.deepEqual(historyCalls, ['/editor/42']);
    assert.equal(intervals.has(intervalId), false);
    assert.match(elements['editor-last-saved'].textContent, /^Last saved: .+/);
    assert.match(elements['editor-status'].textContent, /Draft saved automatically/);
});

test('published and scheduled posts never start automatic draft saving', () => {
    const published = createEditor({body: 'Published', status: 'published'});
    published.fields.body_markdown.value += ' changed';
    published.listeners.get('editor-form:input')();
    assert.equal(published.intervals.size, 0);

    const scheduled = createEditor({body: 'Scheduled', status: 'draft'});
    scheduled.elements['editor-schedule-status'].dataset.scheduledAt = '1800000000';
    scheduled.fields.body_markdown.value += ' changed';
    scheduled.listeners.get('editor-form:input')();
    assert.equal(scheduled.intervals.size, 0);
});

test('autosave posts existing drafts to their current editor URL', async () => {
    const {listeners, fields, intervals, requests} = createEditor({
        body: 'Saved draft', status: 'draft', path: '/editor/7?saved=1', postId: 7
    });
    fields.body_markdown.value = 'Updated saved draft';
    listeners.get('editor-form:input')();

    const saving = [...intervals.values()][0].callback();
    assert.equal(new URL(requests[0].url).pathname, '/editor/7');
    requests[0].resolve({
        ok: true,
        text: async () => JSON.stringify({post_id: 7, updated_at: Math.floor(Date.now() / 1000)})
    });
    await saving;
});

test('edits made during an autosave remain dirty for the next save', async () => {
    const {listeners, fields, intervals, requests} = createEditor({body: 'First version', status: 'draft'});
    fields.body_markdown.value = 'First version updated';
    listeners.get('editor-form:input')();
    const interval = [...intervals.values()][0];
    const firstSave = interval.callback();

    fields.body_markdown.value = 'A newer version';
    listeners.get('editor-form:input')();
    requests[0].resolve({
        ok: true,
        text: async () => JSON.stringify({post_id: 43, updated_at: Math.floor(Date.now() / 1000)})
    });
    await firstSave;
    assert.equal(intervals.size, 1);

    const secondSave = [...intervals.values()][0].callback();
    assert.deepEqual(
        requests[1].request.body.values.filter(([name]) => name === 'body_markdown'),
        [['body_markdown', 'A newer version']]
    );
    requests[1].resolve({
        ok: true,
        text: async () => JSON.stringify({post_id: 43, updated_at: Math.floor(Date.now() / 1000)})
    });
    await secondSave;
    assert.equal(intervals.size, 0);
});

test('autosave reports a concise error when the server does not return JSON', async () => {
    const {listeners, fields, elements, intervals, requests} = createEditor({body: 'Draft', status: 'draft'});
    fields.body_markdown.value = 'Changed draft';
    listeners.get('editor-form:input')();

    const saving = [...intervals.values()][0].callback();
    requests[0].resolve({
        ok: true,
        status: 200,
        headers: {get: () => 'text/html; charset=UTF-8'},
        text: async () => '<!doctype html><html></html>'
    });
    await saving;

    assert.match(elements['editor-status'].textContent, /server could not confirm the save/);
    assert.doesNotMatch(elements['editor-status'].textContent, /HTTP 200|text\/html/);
});
