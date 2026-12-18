(() => {
    const selector = 'img[data-image-reveal]';
    const reveal = (image) => {
        image.classList.remove('image-reveal--error');
        image.classList.add('image-reveal--ready');
    };
    const fail = (image) => {
        image.classList.remove('image-reveal--ready');
        image.classList.add('image-reveal--error');
    };
    const finish = (image) => {
        if (!image.complete) return;
        if (image.naturalWidth === 0) {
            fail(image);
            return;
        }
        if (typeof image.decode !== 'function') {
            reveal(image);
            return;
        }
        try {
            image.decode().then(() => reveal(image)).catch(() => {
                if (image.naturalWidth > 0) reveal(image);
                else fail(image);
            });
        } catch {
            reveal(image);
        }
    };
    const prepare = (image) => {
        if (image.dataset.imageRevealReady) return;
        image.dataset.imageRevealReady = '1';
        image.addEventListener('load', () => finish(image), {once: true});
        image.addEventListener('error', () => fail(image), {once: true});
        if (image.complete) finish(image);
    };
    const scan = (node) => {
        if (!(node instanceof Element)) return;
        if (node.matches(selector)) prepare(node);
        node.querySelectorAll(selector).forEach(prepare);
    };

    document.querySelectorAll(selector).forEach(prepare);
    new MutationObserver((records) => {
        records.forEach((record) => record.addedNodes.forEach(scan));
    }).observe(document.documentElement, {childList: true, subtree: true});
})();
