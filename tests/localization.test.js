const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(
    path.join(__dirname, '..', 'public', 'assets', 'js', 'localization.js'),
    'utf8'
);

function createLocalization(translations, nodes = [], elements = [], documentElement = {
    lang: 'de',
    removeAttribute() {}
}) {
    const catalog = {textContent: JSON.stringify(translations)};
    const body = {
        nodeType: 1,
        matches: () => false,
        closest: () => null,
        hasAttribute: () => false,
        querySelectorAll: () => elements
    };
    const window = {location: {protocol: 'https:'}};
    const document = {
        body,
        documentElement,
        querySelector(selector) {
            if (selector === '#inklet-localization-data') return catalog;
            return null;
        },
        createTreeWalker() {
            let index = 0;
            return {
                nextNode() {
                    return nodes[index++] || null;
                },
                get currentNode() {
                    return nodes[index - 1];
                }
            };
        }
    };
    class Observer {
        observe() {}
    }
    vm.runInNewContext(source, {
        document,
        window,
        Node: {TEXT_NODE: 3, ELEMENT_NODE: 1},
        NodeFilter: {SHOW_TEXT: 4},
        MutationObserver: Observer,
        console
    });
    return window.InkletI18n;
}

test('localization translates exact phrases and interpolated toast text', () => {
    const i18n = createLocalization({
        Search: 'Suchen',
        'Delete {count} selected posts? This cannot be undone.':
            '{count} ausgewählte Beiträge löschen? Dieser Vorgang kann nicht rückgängig gemacht werden.'
    });

    assert.equal(i18n.translate('Search'), 'Suchen');
    assert.equal(
        i18n.translate('Delete 3 selected posts? This cannot be undone.'),
        '3 ausgewählte Beiträge löschen? Dieser Vorgang kann nicht rückgängig gemacht werden.'
    );
});

test('initial page text is translated without changing protected user content', () => {
    const regularText = {
        nodeType: 3,
        nodeValue: ' Search ',
        parentElement: {closest: () => null}
    };
    const userContent = {
        nodeType: 3,
        nodeValue: 'Search',
        parentElement: {closest: () => ({})}
    };
    createLocalization({Search: 'Suchen'}, [regularText, userContent]);

    assert.equal(regularText.nodeValue, ' Suchen ');
    assert.equal(userContent.nodeValue, 'Search');
});

test('the page is revealed after its initial translations are applied', () => {
    const documentElement = {
        lang: 'de',
        pending: true,
        removeAttribute(name) {
            if (name === 'data-localization-pending') this.pending = false;
        }
    };
    const text = {
        nodeType: 3,
        nodeValue: ' Search ',
        parentElement: {closest: () => null}
    };
    createLocalization({Search: 'Suchen'}, [text], [], documentElement);

    assert.equal(text.nodeValue, ' Suchen ');
    assert.equal(documentElement.pending, false);
});

test('dashboard writing dates and word counts use the selected language', () => {
    const attributes = {
        'data-date': '2026-12-30',
        'data-words': '1234',
        title: 'Wed, Dec 30, 2026: 1,234 words',
        'aria-label': 'Wed, Dec 30, 2026: 1,234 words'
    };
    const day = {
        nodeType: 1,
        matches: selector => selector === '.writing-heatmap__day[data-date][data-words]',
        closest: () => null,
        hasAttribute: name => Object.prototype.hasOwnProperty.call(attributes, name),
        getAttribute: name => attributes[name],
        setAttribute: (name, value) => { attributes[name] = value; }
    };
    const documentElement = {
        lang: 'de',
        removeAttribute() {}
    };
    createLocalization({word: 'Wort', words: 'Wörter'}, [], [day], documentElement);
    const date = new Date('2026-12-30T12:00:00');
    const dateLabel = new Intl.DateTimeFormat('de', {
        day: 'numeric',
        month: 'short',
        weekday: 'short',
        year: 'numeric'
    }).format(date);
    const expected = `${dateLabel}: 1.234 Wörter`;

    assert.equal(attributes.title, expected);
    assert.equal(attributes['aria-label'], expected);
});

test('accessible labels and native confirmation prompts use the selected language', () => {
    const attributes = {
        'aria-label': 'Report this post',
        onsubmit: "return confirm('Disable two-factor authentication?')"
    };
    const form = {
        nodeType: 1,
        matches: () => false,
        closest: () => null,
        hasAttribute: name => Object.prototype.hasOwnProperty.call(attributes, name),
        getAttribute: name => attributes[name],
        setAttribute: (name, value) => { attributes[name] = value; }
    };
    createLocalization({
        'Report this post': 'Diesen Beitrag melden',
        'Disable two-factor authentication?': 'Zwei-Faktor-Authentifizierung deaktivieren?'
    }, [], [form]);

    assert.equal(attributes['aria-label'], 'Diesen Beitrag melden');
    assert.equal(
        attributes.onsubmit,
        "return confirm('Zwei-Faktor-Authentifizierung deaktivieren?')"
    );
});
