import { Controller } from '@hotwired/stimulus';

// Keep in sync with the inline script in templates/base.html.twig
const STORAGE_KEY = 'cairn-theme';
const THEMES = ['system', 'light', 'dark'];

/*
 * Theme switcher: "system" follows the OS, "light"/"dark" force a theme by
 * setting <html data-theme>, which drives `color-scheme` and the light-dark() tokens.
 */
export default class extends Controller {
    static targets = ['option'];

    connect() {
        this.render(this.storedTheme());
    }

    select(event) {
        const theme = event.params.theme;
        if (!THEMES.includes(theme)) {
            return;
        }

        try {
            if (theme === 'system') {
                localStorage.removeItem(STORAGE_KEY);
            } else {
                localStorage.setItem(STORAGE_KEY, theme);
            }
        } catch {
            // Storage unavailable (private mode): the choice only lasts for this page.
        }

        this.apply(theme);
        this.render(theme);
    }

    storedTheme() {
        try {
            const theme = localStorage.getItem(STORAGE_KEY);
            return theme === 'light' || theme === 'dark' ? theme : 'system';
        } catch {
            return 'system';
        }
    }

    apply(theme) {
        if (theme === 'system') {
            delete document.documentElement.dataset.theme;
        } else {
            document.documentElement.dataset.theme = theme;
        }
    }

    render(theme) {
        this.optionTargets.forEach((option) => {
            option.setAttribute('aria-pressed', String(option.dataset.themeThemeParam === theme));
        });
    }
}
