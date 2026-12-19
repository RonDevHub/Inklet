document.addEventListener('DOMContentLoaded', () => {
    const theme = document.getElementById('blog_theme');
    const visibilityOptions = document.querySelectorAll('input[name="visibility"]');
    const passwordSection = document.querySelector('[data-visibility-password]');
    const passwordInput = document.getElementById('visibility_password');
    const passwordStatus = document.querySelector('[data-password-status]');
    const updateVisibility = () => {
        if (!passwordSection) return;
        const passwordSelected = document.querySelector('input[name="visibility"]:checked')?.value === 'password';
        passwordSection.hidden = !passwordSelected;
        if (!passwordSelected && passwordStatus) passwordStatus.textContent = '';
    };

    visibilityOptions.forEach((option) => option.addEventListener('change', updateVisibility));
    updateVisibility();

    const generatePassword = document.querySelector('[data-generate-password]');
    if (generatePassword && passwordInput) {
        generatePassword.addEventListener('click', () => {
            const characters = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%_-';
            const bytes = new Uint8Array(24);
            if (!window.crypto?.getRandomValues) {
                if (passwordStatus) passwordStatus.textContent = 'Your browser cannot generate a secure password.';
                return;
            }
            const unbiasedLimit = 256 - (256 % characters.length);
            let generated = '';
            while (generated.length < bytes.length) {
                window.crypto.getRandomValues(bytes);
                for (const byte of bytes) {
                    if (byte < unbiasedLimit) generated += characters[byte % characters.length];
                    if (generated.length === bytes.length) break;
                }
            }
            passwordInput.value = generated;
            passwordInput.dispatchEvent(new Event('input', {bubbles: true}));
            if (passwordStatus) passwordStatus.textContent = 'Secure password generated.';
        });
    }

    const copyPassword = document.querySelector('[data-copy-password]');
    if (copyPassword && passwordInput) {
        copyPassword.addEventListener('click', async () => {
            if (!passwordInput.value) {
                if (passwordStatus) passwordStatus.textContent = 'Enter or generate a password first.';
                return;
            }
            if (!navigator.clipboard?.writeText) {
                if (passwordStatus) passwordStatus.textContent = 'Clipboard access is unavailable.';
                return;
            }
            try {
                await navigator.clipboard.writeText(passwordInput.value);
                if (passwordStatus) passwordStatus.textContent = 'Password copied.';
            } catch (error) {
                if (passwordStatus) passwordStatus.textContent = 'Could not copy the password.';
            }
        });
    }

    if (!theme) return;
    const colors = {
      system: { accent: "#315f56", background: "#faf9f6", text: "#252525" },
      paper: { accent: "#315f56", background: "#faf9f6", text: "#252525" },
      midnight: { accent: "#9bc9bb", background: "#171918", text: "#e8e5df" },
      forest: { accent: "#315b3c", background: "#f0f3ec", text: "#202820" },
      rose: { accent: "#9b4d69", background: "#fff5f7", text: "#30232a" },
      ocean: { accent: "#255cb4", background: "#edf5ff", text: "#182d46" },
      arctic: { accent: "#5bbad5", background: "#f4fcff", text: "#203640" },
      nord: { accent: "#5e81ac", background: "#eceff4", text: "#2e3440" },
      sunset: { accent: "#ff6b35", background: "#fff4ee", text: "#4a2a1f" },
      volcano: { accent: "#d63b2f", background: "#fff1ef", text: "#3e1a17" },
      lavender: { accent: "#8b5cf6", background: "#f7f4ff", text: "#30244a" },
      dracula: { accent: "#bd93f9", background: "#282a36", text: "#f8f8f2" },
      emerald: { accent: "#10b981", background: "#f0fdf8", text: "#1f4035" },
      matrix: { accent: "#00ff66", background: "#0d1117", text: "#c9ffd8" },
      gold: { accent: "#d4a017", background: "#fffbea", text: "#4a3b12" },
      parchment: { accent: "#865426", background: "#f9f2e3", text: "#403325" },
      carbon: { accent: "#6b7280", background: "#1f2937", text: "#f3f4f6" },
      graphite: { accent: "#8a8f98", background: "#2b2f36", text: "#e4e7eb" },
      gruvbox: { accent: "#d79921", background: "#282828", text: "#ebdbb2" },
      monokai: { accent: "#a6e22e", background: "#272822", text: "#f8f8f2" },
      tokyonight: { accent: "#7aa2f7", background: "#1a1b26", text: "#c0caf5" },
      cyberpunk: { accent: "#ff00aa", background: "#14091f", text: "#f5dfff" },
      neon: { accent: "#00ff88", background: "#111827", text: "#e5fff4" },
    };
    const preview = document.querySelector('[data-theme-preview]');
    const updatePreview = () => {
        if (!preview) return;
        const values = {};
        ['accent', 'background', 'text'].forEach((name) => {
            const input = document.querySelector(`[data-color="${name}"]`);
            if (!input) return;
            values[name] = input.value;
            const swatch = preview.querySelector(`[data-theme-preview-swatch="${name}"]`);
            const value = preview.querySelector(`[data-theme-preview-value="${name}"]`);
            if (swatch) swatch.style.backgroundColor = input.value;
            if (value) value.textContent = input.value.toUpperCase();
        });
        if (values.accent) preview.style.setProperty('--preview-accent', values.accent);
        if (values.background) preview.style.setProperty('--preview-background', values.background);
        if (values.text) preview.style.setProperty('--preview-text', values.text);
        const selectedTheme = theme.options[theme.selectedIndex];
        const previewName = preview.querySelector('[data-theme-preview-name]');
        if (selectedTheme && previewName) previewName.textContent = selectedTheme.textContent.trim();
        document.querySelectorAll('[data-preview-font]').forEach((select) => {
            const selectedFont = select.options[select.selectedIndex];
            if (selectedFont) preview.style.setProperty(`--preview-${select.dataset.previewFont}-font`, selectedFont.dataset.fontStack);
        });
    };
    const updateDefaults = () => {
        const defaults = colors[theme.value] || colors.paper;
        Object.entries(defaults).forEach(([name, value]) => {
            const input = document.querySelector(`[data-color="${name}"]`);
            const reset = document.querySelector(`[data-reset-color="${name}"]`);
            if (input && (input.dataset.hasCustom !== '1' || reset?.checked)) input.value = value;
        });
        updatePreview();
    };
    updateDefaults();
    theme.addEventListener('change', updateDefaults);
    document.querySelectorAll('[data-preview-font]').forEach((select) => {
        select.addEventListener('change', updatePreview);
    });
    document.querySelectorAll('[data-reset-color]').forEach((reset) => {
        reset.addEventListener('change', () => {
            const input = document.querySelector(`[data-color="${reset.dataset.resetColor}"]`);
            const customState = input ? document.querySelector(`[name="${input.name}_custom"]`) : null;
            if (reset.checked && customState) {
                customState.value = '0';
            }
            updateDefaults();
        });
    });
    document.querySelectorAll('[data-color]').forEach((input) => {
        input.addEventListener('input', () => {
            input.dataset.hasCustom = '1';
            const customState = document.querySelector(`[name="${input.name}_custom"]`);
            if (customState) {
                customState.value = '1';
            }
            const reset = document.querySelector(`[data-reset-color="${input.dataset.color}"]`);
            if (reset) reset.checked = false;
            updatePreview();
        });
    });
});
