import { Controller } from '@hotwired/stimulus';

/*
 * Adds and removes rows of a Symfony CollectionType (allow_add / allow_delete), e.g. the phone
 * numbers of a contact. Markup:
 *   <div data-controller="form-collection"
 *        data-form-collection-prototype-value="{{ form_widget(form.items.vars.prototype)|e('html_attr') }}"
 *        data-form-collection-index-value="{{ form.items|length > 0 ? form.items|last.vars.name + 1 : 0 }}">
 *     <ul data-form-collection-target="list">
 *       <li data-form-collection-target="item">… <button data-action="form-collection#remove">…</li>
 *     </ul>
 *     <button type="button" data-action="form-collection#add">Ajouter</button>
 *   </div>
 * The prototype is rendered as a whole row (see `templates/contact/_phone_row.html.twig`) under
 * the `__name__` placeholder. Focus moves to the first text field of a new row, and back to the
 * "add" button when a row is removed.
 */
export default class extends Controller {
    static targets = ['list', 'item', 'addButton'];
    static values = { prototype: String, index: Number };

    add() {
        const template = document.createElement('template');
        template.innerHTML = this.prototypeValue.replaceAll('__name__', String(this.indexValue)).trim();
        const row = template.content.firstElementChild;
        this.indexValue++;
        this.listTarget.append(row);
        // The first text field (e.g. the number: its type already has a sensible default)
        (row.querySelector('input:not([type="hidden"])') ?? row.querySelector('select'))?.focus();
    }

    remove(event) {
        event.currentTarget.closest('[data-form-collection-target="item"]')?.remove();
        if (this.hasAddButtonTarget) {
            this.addButtonTarget.focus();
        }
    }
}
