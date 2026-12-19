const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(
    path.join(__dirname, '..', 'public', 'assets', 'js', 'reading-progress.js'),
    'utf8'
);

function createProgress({articleHeight = 2000, articleTop = 500, viewportHeight = 800} = {}) {
    const listeners = {};
    const window = {
        scrollY: 0,
        innerHeight: viewportHeight,
        addEventListener(type, callback) {
            listeners[type] = callback;
        }
    };
    const progress = {
        attributes: {},
        firstElementChild: {style: {}},
        setAttribute(name, value) {
            this.attributes[name] = value;
        }
    };
    const article = {
        offsetHeight: articleHeight,
        getBoundingClientRect() {
            return {top: articleTop - window.scrollY};
        }
    };
    const document = {
        getElementById(id) {
            return id === 'reading-progress' ? progress : article;
        }
    };
    vm.runInNewContext(source, {
        document,
        window,
        requestAnimationFrame: (callback) => callback()
    });
    return {progress, listeners, window};
}

test('reading progress tracks the article scroll range and exposes its value accessibly', () => {
    const {progress, listeners, window} = createProgress();
    assert.equal(progress.firstElementChild.style.width, '0%');
    assert.equal(progress.attributes['aria-valuenow'], '0');

    window.scrollY = 1100;
    listeners.scroll();
    assert.equal(progress.firstElementChild.style.width, '50%');
    assert.equal(progress.attributes['aria-valuenow'], '50');

    window.scrollY = 1700;
    listeners.scroll();
    assert.equal(progress.firstElementChild.style.width, '100%');
    assert.equal(progress.attributes['aria-valuenow'], '100');
});

test('short articles report complete when their start reaches the viewport top', () => {
    const {progress, listeners, window} = createProgress({
        articleHeight: 400,
        articleTop: 500,
        viewportHeight: 800
    });
    assert.equal(progress.attributes['aria-valuenow'], '0');
    window.scrollY = 500;
    listeners.scroll();
    assert.equal(progress.firstElementChild.style.width, '100%');
});
