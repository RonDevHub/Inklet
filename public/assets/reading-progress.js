(() => {
    const progress = document.getElementById('reading-progress');
    const article = document.getElementById('post-article');
    if (!progress || !article || !progress.firstElementChild) return;

    const fill = progress.firstElementChild;
    let updateScheduled = false;
    const update = () => {
        const articleTop = article.getBoundingClientRect().top + window.scrollY;
        const scrollDistance = article.offsetHeight - window.innerHeight;
        const fraction = scrollDistance > 0
            ? (window.scrollY - articleTop) / scrollDistance
            : (window.scrollY >= articleTop ? 1 : 0);
        const percent = Math.round(Math.max(0, Math.min(1, fraction)) * 100);
        fill.style.width = `${percent}%`;
        progress.setAttribute('aria-valuenow', String(percent));
    };
    const scheduleUpdate = () => {
        if (updateScheduled) return;
        updateScheduled = true;
        requestAnimationFrame(() => {
            updateScheduled = false;
            update();
        });
    };

    window.addEventListener('scroll', scheduleUpdate, {passive: true});
    window.addEventListener('resize', scheduleUpdate);
    update();
})();
