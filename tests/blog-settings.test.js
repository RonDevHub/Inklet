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
    const source = fs.readFileSync('public/assets/blog-settings.js', 'utf8');

    vm.runInNewContext(source, {document});
    listeners.ready();
    assert.equal(previewProperties['--preview-title-font'], '"Inklet Lora", Georgia, serif');
    assert.equal(previewProperties['--preview-article-font'], '"Inklet Inter", Arial, sans-serif');
    assert.equal(previewProperties['--preview-code-font'], '"Inklet JetBrains Mono", monospace');

    fontSelects[2].selectedIndex = 1;
    listeners.code();
    assert.equal(previewProperties['--preview-code-font'], '"Inklet Fira Code", monospace');
});
