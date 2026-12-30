(() => {
    const revealPage = () => document.documentElement.removeAttribute('data-localization-pending');
    const catalogElement = document.querySelector('#inklet-localization-data');
    if (!catalogElement) {
        revealPage();
        return;
    }

    let translations;
    try {
        translations = JSON.parse(catalogElement.textContent);
    } catch (error) {
        console.error('Inklet localization data could not be loaded.', error);
        revealPage();
        return;
    }

    const escapePattern = value => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const dynamicTranslations = Object.entries(translations)
        .filter(([source]) => source.includes('{'))
        .map(([source, target]) => ({
            source,
            target,
            placeholders: source.match(/\{[a-zA-Z][a-zA-Z0-9_]*\}/g) || [],
            pattern: new RegExp(`^${source
                .split(/(\{[a-zA-Z][a-zA-Z0-9_]*\})/g)
                .map(part => /^\{[a-zA-Z][a-zA-Z0-9_]*\}$/.test(part) ? '(.+?)' : escapePattern(part))
                .join('')}$`)
        }));
    const phraseTranslations = Object.keys(translations)
        .filter(source => source.includes(' '))
        .sort((left, right) => right.length - left.length);

    const translate = value => {
        const text = String(value);
        if (Object.prototype.hasOwnProperty.call(translations, text)) {
            return translations[text];
        }
        for (const entry of dynamicTranslations) {
            const match = text.match(entry.pattern);
            if (!match) continue;
            let translated = entry.target;
            entry.placeholders.forEach((placeholder, index) => {
                const value = ['{message}', '{error}'].includes(placeholder)
                    ? translate(match[index + 1])
                    : match[index + 1];
                translated = translated.replace(placeholder, value);
            });
            return translated;
        }
        let translated = text;
        phraseTranslations.forEach(source => {
            if (!translated.includes(source)) return;
            translated = translated.replace(
                new RegExp(escapePattern(source), 'g'),
                translations[source]
            );
        });
        if (translated !== text) return translated;
        return text;
    };

    const excludedContent = '.post-content, .post-body, .blog-description, .blog-signature, .legal-page__content, .community-announcement-banner > div, .community-announcement-banner h2, .community-message__body, .community-thread-card__preview, .community-thread-card strong, .community-case strong, .community-conversation__heading h2, .post-card__title-row, .search-result h3, .site-brand strong, #post-article h1, #post-article h2, .blog-manager-card h2, .active-blog-panel h2, .admin-user-card summary, [data-user-content], script, style, textarea, code, pre';
    const excluded = node => node.parentElement && node.parentElement.closest(excludedContent);
    const translateText = node => {
        if (excluded(node)) return;
        const value = node.nodeValue;
        const trimmed = value.trim();
        if (!trimmed) return;
        const translated = translate(trimmed);
        if (translated !== trimmed) {
            const start = value.indexOf(trimmed);
            node.nodeValue = value.slice(0, start) + translated + value.slice(start + trimmed.length);
        }
    };
    const translatableAttributes = ['aria-label', 'title', 'alt', 'placeholder', 'data-confirm-message', 'data-no-selection', 'onsubmit'];
    const translateElement = element => {
        if (element.closest(excludedContent) && !element.matches('textarea')) return;
        if (element.matches('.writing-heatmap__day[data-date][data-words]')) {
            const date = new Date(`${element.getAttribute('data-date')}T12:00:00`);
            const words = Number(element.getAttribute('data-words'));
            if (Number.isFinite(date.getTime()) && Number.isFinite(words)) {
                const language = document.documentElement.lang;
                const dateLabel = new Intl.DateTimeFormat(language, {
                    day: 'numeric',
                    month: 'short',
                    weekday: 'short',
                    year: 'numeric'
                }).format(date);
                const count = new Intl.NumberFormat(language).format(words);
                const wordLabel = translate(words === 1 ? 'word' : 'words');
                const label = `${dateLabel}: ${count} ${wordLabel}`;
                ['aria-label', 'title'].forEach(attribute => {
                    if (element.getAttribute(attribute) !== label) {
                        element.setAttribute(attribute, label);
                    }
                });
            }
        }
        translatableAttributes.forEach(attribute => {
            if (!element.hasAttribute(attribute)) return;
            const value = element.getAttribute(attribute);
            const translated = attribute === 'onsubmit'
                ? value.replace(/confirm\('([^']*)'\)/, (match, message) => {
                    const localized = translate(message).replace(/\\/g, '\\\\').replace(/'/g, "\\'");
                    return `confirm('${localized}')`;
                })
                : translate(value);
            if (translated !== value) element.setAttribute(attribute, translated);
        });
    };
    const translateSubtree = root => {
        if (root.nodeType === Node.TEXT_NODE) {
            translateText(root);
            return;
        }
        if (root.nodeType !== Node.ELEMENT_NODE || root.matches(excludedContent)) return;
        translateElement(root);
        const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
        while (walker.nextNode()) translateText(walker.currentNode);
        root.querySelectorAll('*').forEach(translateElement);
    };

    window.InkletI18n = {translate};
    translateSubtree(document.body);
    const observer = new MutationObserver(records => {
        records.forEach(record => {
            if (record.type === 'attributes') {
                translateElement(record.target);
            } else {
                record.addedNodes.forEach(translateSubtree);
            }
        });
    });
    observer.observe(document.body, {
        subtree: true,
        childList: true,
        attributes: true,
        attributeFilter: translatableAttributes
    });

    const languageSelector = document.querySelector('[data-language-selector]');
    if (languageSelector) {
        languageSelector.value = document.documentElement.lang;
        languageSelector.addEventListener('change', () => {
            const selectedLanguage = languageSelector.value;
            if (!/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/i.test(selectedLanguage)) return;
            const secure = window.location.protocol === 'https:' ? '; Secure' : '';
            document.cookie = `inklet_language=${encodeURIComponent(selectedLanguage)}; Path=/; Max-Age=31536000; SameSite=Lax${secure}`;
            window.location.reload();
        });
    }
    revealPage();
})();
