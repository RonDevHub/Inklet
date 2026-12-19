const assert = require('node:assert/strict');
const fs = require('node:fs');
const test = require('node:test');
const vm = require('node:vm');

test('font selections update their matching live-preview typography', () => {
    const listeners = {};
    const previewProperties = {};
    const previewElements = new Map();
    const colors = ['accent', 'background', 'text'].map((name) => ({
        value: '#123456',
        dataset: {hasCustom: '1'},
        addEventListener() {},
        name: `${name}_color`,
    }));
    colors.forEach((input) => {
        const name = input.name.replace('_color', '');
        previewElements.set(`[data-theme-preview-swatch="${name}"]`, {style: {}});
        previewElements.set(`[data-theme-preview-value="${name}"]`, {textContent: ''});
    });
    previewElements.set('[data-theme-preview-name]', {textContent: ''});

    const makeFontSelect = (role, stacks, selectedIndex) => ({
        dataset: {previewFont: role},
        options: stacks.map((fontStack) => ({dataset: {fontStack}})),
        selectedIndex,
        addEventListener(event, listener) {
            listeners[role] = listener;
        },
    });
    const fontSelects = [
        makeFontSelect('title', ['"Inklet Lora", Georgia, serif'], 0),
        makeFontSelect('article', ['"Inklet Inter", Arial, sans-serif'], 0),
        makeFontSelect('code', ['"Inklet JetBrains Mono", monospace', '"Inklet Fira Code", monospace'], 0),
    ];
    const theme = {
        value: 'paper',
        options: [{textContent: 'Paper'}],
        selectedIndex: 0,
        addEventListener() {},
    };
    const preview = {
        style: {setProperty(name, value) { previewProperties[name] = value; }},
        querySelector(selector) { return previewElements.get(selector) || null; },
    };
    const document = {
        addEventListener(event, listener) {
            if (event === 'DOMContentLoaded') listeners.ready = listener;
        },
        getElementById(id) { return id === 'blog_theme' ? theme : null; },
        querySelector(selector) {
            if (selector === '[data-theme-preview]') return preview;
            const color = selector.match(/^\[data-color="(.*)"\]$/);
            return color ? colors.find((input) => input.name === `${color[1]}_color`) || null : null;
        },
        querySelectorAll(selector) {
            if (selector === '[data-preview-font]') return fontSelects;
            if (selector === '[data-color]') return colors;
            return [];
        },
    };
    const source = fs.readFileSync('public/assets/js/blog-settings.js', 'utf8');

    vm.runInNewContext(source, {document});
    listeners.ready();
    assert.equal(previewProperties['--preview-title-font'], '"Inklet Lora", Georgia, serif');
    assert.equal(previewProperties['--preview-article-font'], '"Inklet Inter", Arial, sans-serif');
    assert.equal(previewProperties['--preview-code-font'], '"Inklet JetBrains Mono", monospace');

    fontSelects[2].selectedIndex = 1;
    listeners.code();
    assert.equal(previewProperties['--preview-code-font'], '"Inklet Fira Code", monospace');
});

test('the password field appears only when password visibility is selected', () => {
    const listeners = {};
    const radios = ['unlisted', 'public', 'private', 'password'].map((value) => ({
        value,
        checked: value === 'unlisted',
        addEventListener(event, listener) { listeners[value] = listener; },
    }));
    const passwordSection = {hidden: true};
    const document = {
        addEventListener(event, listener) { if (event === 'DOMContentLoaded') listeners.ready = listener; },
        getElementById() { return null; },
        querySelector(selector) {
            if (selector === '[data-visibility-password]') return passwordSection;
            if (selector === 'input[name="visibility"]:checked') return radios.find((radio) => radio.checked);
            return null;
        },
        querySelectorAll(selector) { return selector === 'input[name="visibility"]' ? radios : []; },
    };
    const source = fs.readFileSync('public/assets/js/blog-settings.js', 'utf8');

    vm.runInNewContext(source, {document});
    listeners.ready();
    assert.equal(passwordSection.hidden, true);

    radios[0].checked = false;
    radios[3].checked = true;
    listeners.password();
    assert.equal(passwordSection.hidden, false);

    radios[3].checked = false;
    radios[1].checked = true;
    listeners.public();
    assert.equal(passwordSection.hidden, true);
});

test('password generation and copy buttons handle the field value', async () => {
    const listeners = {};
    const copiedValues = [];
    const passwordInput = {
        value: '',
        dispatchEvent() {},
    };
    const status = {textContent: ''};
    const document = {
        addEventListener(event, listener) { if (event === 'DOMContentLoaded') listeners.ready = listener; },
        getElementById(id) { return id === 'visibility_password' ? passwordInput : null; },
        querySelector(selector) {
            if (selector === '[data-generate-password]') return {addEventListener(event, listener) { listeners.generate = listener; }};
            if (selector === '[data-copy-password]') return {addEventListener(event, listener) { listeners.copy = listener; }};
            if (selector === '[data-visibility-password]') return {hidden: true};
            if (selector === '[data-password-status]') return status;
            if (selector === '#visibility_password') return passwordInput;
            return null;
        },
        querySelectorAll() { return []; },
    };
    const source = fs.readFileSync('public/assets/js/blog-settings.js', 'utf8');

    vm.runInNewContext(source, {
        document,
        window: {crypto: {getRandomValues(bytes) { bytes.fill(15); return bytes; }}},
        navigator: {clipboard: {async writeText(value) { copiedValues.push(value); }}},
        Event: class {},
    });
    listeners.ready();
    listeners.generate();
    assert.equal(passwordInput.value.length, 24);
    assert.equal(status.textContent, 'Secure password generated.');

    await listeners.copy();
    assert.deepEqual(copiedValues, [passwordInput.value]);
    assert.equal(status.textContent, 'Password copied.');
});
