const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function createDashboard() {
    const listeners = new Map();
    const requests = [];
    const historyEntries = [];
    const assignedLocations = [];
    let activeSection = {
        attributes: {},
        setAttribute(name, value) { this.attributes[name] = value; },
        removeAttribute(name) { delete this.attributes[name]; },
        replaceWith(next) { activeSection = next; }
    };
    const navigationStatus = {textContent: ''};
    const nextSection = {id: 'updated-dashboard-posts'};
    const document = {
        addEventListener(type, callback) { listeners.set(type, callback); },
        querySelector(selector) {
            if (selector === '.dashboard-posts') return activeSection;
            if (selector === '#dashboard-navigation-status') return navigationStatus;
            return null;
        }
    };
    class MockDOMParser {
        parseFromString() {
            return {querySelector: (selector) => selector === '.dashboard-posts' ? nextSection : null};
        }
    }
    class MockFormData {
        constructor(form) { this.entries = form.entries; }
        [Symbol.iterator]() { return this.entries[Symbol.iterator](); }
    }
    const window = {
        location: {
            href: 'https://inklet.example/dashboard',
            origin: 'https://inklet.example',
            assign(url) { assignedLocations.push(url); }
        },
        history: {pushState(state, title, url) { historyEntries.push({state, url}); }},
        addEventListener(type, callback) { listeners.set(type, callback); }
    };
    const context = {
        document,
        window,
        URL,
        URLSearchParams,
        FormData: MockFormData,
        DOMParser: MockDOMParser,
        fetch: async (url, request) => {
            requests.push({url, request});
            return {ok: true, text: async () => '<html>dashboard page</html>'};
        }
    };
    vm.runInNewContext(
        fs.readFileSync(path.join(__dirname, '..', 'public', 'assets', 'js', 'dashboard.js'), 'utf8'),
        context
    );
    listeners.get('DOMContentLoaded')();
    return {listeners, requests, historyEntries, assignedLocations, navigationStatus, get activeSection() { return activeSection; }};
}

test('dashboard filters update the post list without a full page navigation', async () => {
    const dashboard = createDashboard();
    let prevented = false;
    const link = {href: 'https://inklet.example/dashboard?filter=draft', target: ''};
    await dashboard.listeners.get('click')({
        target: {closest: () => link},
        defaultPrevented: false,
        button: 0,
        preventDefault() { prevented = true; }
    });

    assert.equal(prevented, true);
    assert.equal(dashboard.requests[0].url, link.href);
    assert.equal(dashboard.requests[0].request.headers['X-Requested-With'], 'XMLHttpRequest');
    assert.equal(dashboard.activeSection.id, 'updated-dashboard-posts');
    assert.equal(dashboard.historyEntries[0].url, link.href);
    assert.deepEqual(dashboard.assignedLocations, []);
    assert.equal(dashboard.navigationStatus.textContent, 'Posts updated.');
});

test('dashboard search submits asynchronously while keeping the selected filter', async () => {
    const dashboard = createDashboard();
    let prevented = false;
    const form = {
        action: 'https://inklet.example/dashboard',
        entries: [['filter', 'published'], ['q', 'draft essay']],
        matches: (selector) => selector === '.dashboard-search'
    };
    await dashboard.listeners.get('submit')({
        target: form,
        preventDefault() { prevented = true; }
    });

    assert.equal(prevented, true);
    assert.equal(
        dashboard.requests[0].url,
        'https://inklet.example/dashboard?filter=published&q=draft+essay'
    );
    assert.equal(dashboard.activeSection.id, 'updated-dashboard-posts');
    assert.deepEqual(dashboard.assignedLocations, []);
});
