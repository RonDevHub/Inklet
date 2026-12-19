const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(
    path.join(__dirname, '..', 'public', 'assets', 'js', 'reactions.js'),
    'utf8'
);

function createButton(key, label, active = false) {
    const attributes = {'aria-pressed': active ? 'true' : 'false'};
    const classes = new Set(active ? ['is-selected'] : []);
    return {
        dataset: {reaction: key, label},
        classList: {
            toggle(name, enabled) {
                if (enabled) classes.add(name);
                else classes.delete(name);
            },
            contains(name) {
                return classes.has(name);
            }
        },
        getAttribute(name) {
            return attributes[name];
        },
        setAttribute(name, value) {
            attributes[name] = value;
        },
        addEventListener(type, handler) {
            this.handler = handler;
        },
        attributes,
        classes,
        disabled: false
    };
}

function createReactions(fetch) {
    const buttons = [
        createButton('love', 'Love', true),
        createButton('insightful', 'Insightful')
    ];
    const totals = Object.fromEntries(buttons.map(button => [button.dataset.reaction, {
        hidden: button.dataset.reaction !== 'love',
        attributes: {},
        classes: new Set(),
        count: {textContent: button.dataset.reaction === 'love' ? '1' : '0'},
        querySelector() { return this.count; },
        setAttribute(name, value) { this.attributes[name] = value; },
        classList: {toggle(name, enabled) {
            if (enabled) this.owner.classes.add(name);
            else this.owner.classes.delete(name);
        }, owner: null}
    }]));
    Object.values(totals).forEach(total => { total.classList.owner = total; });
    const trigger = {
        attributes: {'aria-expanded': 'false'},
        disabled: false,
        addEventListener(type, handler) { this.handler = handler; },
        setAttribute(name, value) { this.attributes[name] = value; },
        focus() { this.focused = true; }
    };
    const picker = {hidden: true};
    const status = {textContent: ''};
    const liveStatus = {textContent: ''};
    let poll;
    const panel = {
        dataset: {endpoint: '/posts/7/reactions'},
        attributes: {},
        hidden: false,
        querySelectorAll() { return buttons; },
        querySelector(selector) {
            if (selector === '[data-reaction-trigger]') return trigger;
            if (selector === '[data-reaction-picker]') return picker;
            if (selector === '[data-reaction-status]') return status;
            if (selector === '[data-reaction-live-status]') return liveStatus;
            if (selector === '[data-reaction-csrf]') return {value: 'csrf-token'};
            const totalMatch = selector.match(/^\[data-reaction-total="([^"]+)"\]$/);
            if (totalMatch) return totals[totalMatch[1]];
            return null;
        },
        setAttribute(name, value) { this.attributes[name] = value; },
        removeAttribute(name) { delete this.attributes[name]; },
        contains(target) { return target === this || target.insidePanel === true; }
    };
    const documentEvents = {};
    vm.runInNewContext(source, {
        document: {
            visibilityState: 'visible',
            querySelector: () => panel,
            addEventListener(type, handler) { documentEvents[type] = handler; }
        },
        window: {setInterval(callback, delay) {
            poll = {callback, delay};
        }},
        fetch,
        URLSearchParams,
        Error
    });
    return {buttons, panel, picker, trigger, totals, status, liveStatus, documentEvents, poll};
}

test('reaction trigger opens a compact picker and selecting a different reaction updates totals', async () => {
    let request;
    const ui = createReactions(async (url, options) => {
        request = {url, options};
        return {
            ok: true,
            json: async () => ({
                counts: {love: 0, insightful: 2},
                current: 'insightful'
            })
        };
    });

    ui.trigger.handler();
    assert.equal(ui.picker.hidden, false);
    assert.equal(ui.trigger.attributes['aria-expanded'], 'true');
    ui.buttons[1].handler();
    await new Promise(resolve => setImmediate(resolve));

    assert.equal(request.url, '/posts/7/reactions');
    assert.equal(request.options.body.get('_csrf'), 'csrf-token');
    assert.equal(request.options.body.get('reaction'), 'insightful');
    assert.equal(ui.buttons[0].getAttribute('aria-pressed'), 'false');
    assert.equal(ui.buttons[1].getAttribute('aria-pressed'), 'true');
    assert.equal(ui.totals.love.hidden, true, 'zero-count reactions are not displayed');
    assert.equal(ui.totals.insightful.hidden, false);
    assert.equal(ui.totals.insightful.count.textContent, '2');
    assert.equal(ui.picker.hidden, true);
    assert.equal(ui.trigger.attributes['aria-label'], 'Change or remove your Insightful reaction');
    assert.equal(ui.status.textContent, 'Your reaction has been saved.');
});

test('clicking the current reaction again removes it and hides zero totals', async () => {
    let submittedReaction;
    const ui = createReactions(async (url, options) => {
        submittedReaction = options.body.get('reaction');
        return {
            ok: true,
            json: async () => ({counts: {love: 0, insightful: 0}, current: null})
        };
    });

    ui.trigger.handler();
    ui.buttons[0].handler();
    await new Promise(resolve => setImmediate(resolve));

    assert.equal(submittedReaction, '');
    assert.equal(ui.buttons[0].getAttribute('aria-pressed'), 'false');
    assert.equal(ui.buttons[1].getAttribute('aria-pressed'), 'false');
    assert.equal(ui.totals.love.hidden, true);
    assert.equal(ui.trigger.attributes['aria-label'], 'React to this post');
    assert.equal(ui.picker.hidden, true);
    assert.equal(ui.status.textContent, 'Your reaction has been removed.');
});

test('Escape closes the picker and returns keyboard focus to the reaction trigger', () => {
    const ui = createReactions(async () => {});

    ui.trigger.handler();
    ui.documentEvents.keydown({key: 'Escape'});

    assert.equal(ui.picker.hidden, true);
    assert.equal(ui.trigger.attributes['aria-expanded'], 'false');
    assert.equal(ui.trigger.focused, true);
});

test('polling refreshes aggregate counts and the current browser reaction', async () => {
    let request;
    const ui = createReactions(async (url, options) => {
        request = {url, options};
        return {
            ok: true,
            status: 200,
            json: async () => ({counts: {love: 2, insightful: 1}, current: 'insightful'})
        };
    });

    await ui.poll.callback();

    assert.equal(ui.poll.delay, 5000);
    assert.equal(request.url, '/posts/7/reactions');
    assert.equal(request.options.method, 'GET');
    assert.equal(request.options.cache, 'no-store');
    assert.equal(ui.totals.love.count.textContent, '2');
    assert.equal(ui.totals.insightful.count.textContent, '1');
    assert.equal(ui.buttons[0].getAttribute('aria-pressed'), 'false');
    assert.equal(ui.buttons[1].getAttribute('aria-pressed'), 'true');
});

test('an in-flight poll cannot overwrite a reaction saved while it was pending', async () => {
    let finishPoll;
    const ui = createReactions(async (url, options) => {
        if (options.method === 'GET') {
            return new Promise(resolve => { finishPoll = resolve; });
        }
        return {
            ok: true,
            json: async () => ({counts: {love: 0, insightful: 1}, current: 'insightful'})
        };
    });

    const pendingPoll = ui.poll.callback();
    ui.buttons[1].handler();
    await new Promise(resolve => setImmediate(resolve));
    finishPoll({
        ok: true,
        status: 200,
        json: async () => ({counts: {love: 1, insightful: 0}, current: 'love'})
    });
    await pendingPoll;

    assert.equal(ui.buttons[0].getAttribute('aria-pressed'), 'false');
    assert.equal(ui.buttons[1].getAttribute('aria-pressed'), 'true');
    assert.equal(ui.totals.insightful.count.textContent, '1');
});
