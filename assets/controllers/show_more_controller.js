import { Controller } from '@hotwired/stimulus';

/*
 * Shows the first items of a long list (e.g. a history) and a button that unfolds the others.
 * Without JavaScript, every item is shown. Markup:
 *   <div data-controller="show-more" data-show-more-limit-value="8">
 *     <ol><li data-show-more-target="item">…</li>…</ol>
 *     <button hidden aria-expanded="false" data-show-more-target="toggle" data-action="show-more#toggle">
 *       <span data-show-more-target="label"></span>
 *     </button>
 *   </div>
 */
export default class extends Controller {
    static targets = ['item', 'toggle', 'label'];
    static values = {
        limit: { type: Number, default: 8 },
        more: { type: String, default: 'Afficher tout ({count} de plus)' },
        less: { type: String, default: 'Réduire' },
    };

    connect() {
        if (this.itemTargets.length <= this.limitValue) {
            return;
        }
        this.toggleTarget.hidden = false;
        this.fold(true);
    }

    toggle() {
        const folding = this.toggleTarget.getAttribute('aria-expanded') === 'true';
        this.fold(folding);
        if (!folding) {
            // Keyboard and screen reader users land on the first item that just appeared
            const first = this.itemTargets[this.limitValue];
            first.tabIndex = -1;
            first.focus();
        }
    }

    fold(folded) {
        this.itemTargets.forEach((item, index) => (item.hidden = folded && index >= this.limitValue));
        this.toggleTarget.setAttribute('aria-expanded', String(!folded));
        this.labelTarget.textContent = folded
            ? this.moreValue.replace('{count}', String(this.itemTargets.length - this.limitValue))
            : this.lessValue;
    }
}
