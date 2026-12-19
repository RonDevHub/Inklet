const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(
    path.join(__dirname, '..', 'public', 'assets', 'js', 'toasts.js'),
    'utf8'
);

function createToastPage(href) {
    const listeners = new Map();
    const addedToasts = [];
    const replacements = [];
    const stack = {
        children: [],
        append(toast) {
            this.children.push(toast);
            addedToasts.push(toast);
        }
    };
    const message = {
        textContent: 'Report sent',
        dataset: {toast: 'success'},
        remove() { this.removed = true; }
    };
    const window = {
        location: {href},
        history: {
            state: {page: 1},
            replaceState(state, title, url) { replacements.push({state, title, url}); }
        },
        addEventListener(type, handler) { listeners.set(type, handler); },
        setTimeout() {}
    };
    const document = {
        addEventListener(type, handler) { listeners.set(type, handler); },
        querySelector(selector) { return selector === '#toast-stack' ? stack : null; },
        querySelectorAll(selector) { return selector === '[data-toast]' ? [message] : []; },
        createElement() {
            return {
                attributes: {},
                className: '',
                setAttribute(name, value) { this.attributes[name] = value; },
                addEventListener() {},
                append() {}
            };
        }
    };
    vm.runInNewContext(source, {document, window, URL});
    listeners.get('DOMContentLoaded')();
    return {addedToasts, message, replacements, window};
}

test('one-time toast parameters are removed while page state and the fragment remain', () => {
    const page = createToastPage('https://inklet.example/post?tab=reports&reported=1#report-post');

    assert.equal(page.addedToasts.length, 1);
    assert.equal(page.message.removed, true);
    assert.equal(page.replacements.length, 1);
    assert.equal(page.replacements[0].state.page, 1);
    const cleanedUrl = new URL(page.replacements[0].url);
    assert.equal(cleanedUrl.search, '?tab=reports');
    assert.equal(cleanedUrl.hash, '#report-post');
});
