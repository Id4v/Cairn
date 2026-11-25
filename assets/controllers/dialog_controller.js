import { Controller } from '@hotwired/stimulus';

/*
 * Companion of templates/_dialog.html.twig. Opening and closing use native invoker commands
 * (commandfor / command="show-modal|close") and closedby="any"; this controller only:
 * - opens the dialog as a modal when the server asks for it (e.g. form re-rendered with errors);
 * - closes it before Turbo caches the page, so "back" never restores an open dialog.
 */
export default class extends Controller {
    static values = { open: Boolean };

    connect() {
        if (this.openValue && !this.element.open) {
            this.element.showModal();
        }

        this.closeBeforeCache = () => this.element.close();
        document.addEventListener('turbo:before-cache', this.closeBeforeCache);
    }

    disconnect() {
        document.removeEventListener('turbo:before-cache', this.closeBeforeCache);
    }
}
