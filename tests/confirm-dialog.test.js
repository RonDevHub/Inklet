const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

function createDialogEnvironment(nativeDialogSupport) {
    const listeners = new Map();
    const classes = new Set();
    const attributes = new Set();
    const dialog = {
        open: false,
        classList: {
            add(name) { classes.add(name); },
            remove(name) { classes.delete(name); },
        },
        setAttribute(name) {
            attributes.add(name);
            if (name === 'open') dialog.open = true;
        },
        removeAttribute(name) {
            attributes.delete(name);
            if (name === 'open') dialog.open = false;
        },
        addEventListener() {},
    };
    if (nativeDialogSupport) {
        dialog.showModal = () => { dialog.open = true; };
        dialog.close = () => { dialog.open = false; };
    }
    const trigger = {
        getAttribute(name) { return name === 'data-confirm-open' ? 'delete-blog-dialog' : null; },
        closest(selector) { return selector === '[data-confirm-open]' ? trigger : null; },
    };
    const closeButton = {
        closest(selector) {
            if (selector === '[data-confirm-close]') return closeButton;
            if (selector === 'dialog') return dialog;
            return null;
        },
    };
    const document = {
        addEventListener(name, callback) { listeners.set(name, callback); },
        querySelectorAll() { return []; },
        getElementById(id) { return id === 'delete-blog-dialog' ? dialog : null; },
    };
    vm.runInNewContext(
        fs.readFileSync(path.join(__dirname, '..', 'public', 'assets', 'js', 'confirm-dialog.js'), 'utf8'),
        {document}
    );
    listeners.get('DOMContentLoaded')();
    return {classes, attributes, closeButton, dialog, listeners, trigger};
}

test('confirmation dialogs open and close with native dialog support', () => {
    const environment = createDialogEnvironment(true);
    environment.listeners.get('click')({target: environment.trigger});
    assert.equal(environment.dialog.open, true);

    environment.listeners.get('click')({target: environment.closeButton});
    assert.equal(environment.dialog.open, false);
});

test('confirmation dialogs remain usable when showModal is unavailable', () => {
    const environment = createDialogEnvironment(false);
    environment.listeners.get('click')({target: environment.trigger});
    assert.equal(environment.attributes.has('open'), true);
    assert.equal(environment.classes.has('confirm-dialog--fallback-open'), true);

    environment.listeners.get('click')({target: environment.closeButton});
    assert.equal(environment.attributes.has('open'), false);
    assert.equal(environment.classes.has('confirm-dialog--fallback-open'), false);
});
