import { Controller } from '@hotwired/stimulus';

/*
 * Folds a long block (e.g. a project note) to a maximum height, with a button to show the rest.
 * Short blocks are left alone and the button stays hidden. Markup:
 *   <div data-controller="collapsible" data-collapsible-max-height-value="240">
 *     <div id="x" class="overflow-hidden" data-collapsible-target="content">…</div>
 *     <button hidden aria-controls="x" aria-expanded="false" data-collapsible-target="toggle"
 *             data-action="collapsible#toggle">
 *       <svg data-collapsible-target="icon">…</svg><span data-collapsible-target="label">Afficher la suite</span>
 *     </button>
 *   </div>
 */
export default class extends Controller {
    static targets = ['content', 'toggle', 'label', 'icon'];
    static values = { maxHeight: { type: Number, default: 240 } };

    connect() {
        // Folding only pays off when it hides a good part of the text
        if (this.contentTarget.scrollHeight <= this.maxHeightValue * 1.25) {
            return;
        }
        this.toggleTarget.hidden = false;
        this.collapse(true);
    }

    toggle() {
        this.collapse(this.toggleTarget.getAttribute('aria-expanded') === 'true');
    }

    collapse(folded) {
        this.contentTarget.style.maxHeight = folded ? `${this.maxHeightValue}px` : '';
        this.toggleTarget.setAttribute('aria-expanded', String(!folded));
        this.labelTarget.textContent = folded ? 'Afficher la suite' : 'Réduire';
        if (this.hasIconTarget) {
            this.iconTarget.style.transform = folded ? '' : 'rotate(180deg)';
        }
    }
}
