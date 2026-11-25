import { Controller } from '@hotwired/stimulus';

// Keep in sync with the inline script in templates/base.html.twig
const STORAGE_KEY = 'cairn-sidebar';
const DESKTOP_QUERY = '(min-width: 48rem)';

/*
 * Collapsible sidebar.
 * - Desktop (md+): expanded by default; collapsing it is remembered (<html data-sidebar="collapsed">).
 * - Mobile: always an icon rail; the toggle opens it over the content until closed or a link is followed
 *   (<html data-sidebar-open>), without being remembered.
 * Visibility of labels is pure CSS (the `expanded:` Tailwind variant); this controller only flips the
 * <html> attributes and keeps aria-expanded accurate.
 */
export default class extends Controller {
    static targets = ['toggle'];

    connect() {
        this.desktop = window.matchMedia(DESKTOP_QUERY);
        this.onMediaChange = () => this.close();
        this.desktop.addEventListener('change', this.onMediaChange);
        // A new page never starts with the mobile overlay open (Turbo keeps <html> attributes)
        this.close();
    }

    disconnect() {
        this.desktop.removeEventListener('change', this.onMediaChange);
    }

    toggle() {
        const root = document.documentElement;

        if (this.desktop.matches) {
            const collapse = root.dataset.sidebar !== 'collapsed';
            if (collapse) {
                root.dataset.sidebar = 'collapsed';
            } else {
                delete root.dataset.sidebar;
            }
            this.store(collapse);
        } else {
            root.toggleAttribute('data-sidebar-open');
        }

        this.syncAria();
    }

    close() {
        document.documentElement.removeAttribute('data-sidebar-open');
        this.syncAria();
    }

    syncAria() {
        const root = document.documentElement;
        const expanded = this.desktop.matches
            ? root.dataset.sidebar !== 'collapsed'
            : root.hasAttribute('data-sidebar-open');

        this.toggleTargets.forEach((button) => button.setAttribute('aria-expanded', String(expanded)));
    }

    store(collapsed) {
        try {
            if (collapsed) {
                localStorage.setItem(STORAGE_KEY, 'collapsed');
            } else {
                localStorage.removeItem(STORAGE_KEY);
            }
        } catch {
            // Storage unavailable (private mode): the choice only lasts for this page.
        }
    }
}
