document.addEventListener('DOMContentLoaded', () => {
    const theme = document.getElementById('blog_theme');
    if (!theme) return;
    const colors = {
        paper: {accent: '#315f56', background: '#faf9f6', text: '#252525'},
        midnight: {accent: '#9bc9bb', background: '#171918', text: '#e8e5df'},
        forest: {accent: '#315b3c', background: '#f0f3ec', text: '#202820'},
        rose: {accent: '#9b4d69', background: '#fff5f7', text: '#30232a'}
    };
    const updateDefaults = () => {
        const defaults = colors[theme.value] || colors.paper;
        Object.entries(defaults).forEach(([name, value]) => {
            const input = document.querySelector(`[data-color="${name}"]`);
            const reset = document.querySelector(`[data-reset-color="${name}"]`);
            if (input && (input.dataset.hasCustom !== '1' || reset?.checked)) input.value = value;
        });
    };
    theme.addEventListener('change', updateDefaults);
    document.querySelectorAll('[data-reset-color]').forEach((reset) => {
        reset.addEventListener('change', updateDefaults);
    });
    document.querySelectorAll('[data-color]').forEach((input) => {
        input.addEventListener('input', () => {
            input.dataset.hasCustom = '1';
            const reset = document.querySelector(`[data-reset-color="${input.dataset.color}"]`);
            if (reset) reset.checked = false;
        });
    });
});
