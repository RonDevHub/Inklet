const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(
    path.join(__dirname, '..', 'public', 'assets', 'js', 'post-report.js'),
    'utf8'
);

function createReportForm() {
    const listeners = new Map();
    const attributes = {'aria-expanded': 'false'};
    const trigger = {
        setAttribute(name, value) { attributes[name] = value; },
        addEventListener(type, handler) { this.handler = handler; },
        contains(target) { return target === this || target.insideTrigger === true; },
        focus() { this.focused = true; }
    };
    const panel = {
        hidden: true,
        contains(target) { return target === this || target.insidePanel === true; }
    };
    const actions = {
        querySelector(selector) {
            if (selector === '[data-report-trigger]') return trigger;
            if (selector === '[data-report-panel]') return panel;
            return null;
        }
    };
    vm.runInNewContext(source, {
        document: {
            querySelector: () => actions,
            addEventListener(type, handler) { listeners.set(type, handler); }
        }
    });
    return {actions, attributes, listeners, panel, trigger};
}

test('report form toggles, closes on outside click, and supports Escape', () => {
    const form = createReportForm();

    form.trigger.handler();
    assert.equal(form.panel.hidden, false);
    assert.equal(form.attributes['aria-expanded'], 'true');

    form.listeners.get('click')({target: {insidePanel: true}});
    assert.equal(form.panel.hidden, false, 'interacting with the form does not close it');

    form.listeners.get('click')({target: {}});
    assert.equal(form.panel.hidden, true);

    form.trigger.handler();
    form.listeners.get('keydown')({key: 'Escape'});
    assert.equal(form.panel.hidden, true);
    assert.equal(form.attributes['aria-expanded'], 'false');
    assert.equal(form.trigger.focused, true);
});
