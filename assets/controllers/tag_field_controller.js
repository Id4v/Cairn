import { Controller } from '@hotwired/stimulus';

/*
 * Accessibility fixes for the Tom Select instance of a tag field (App\Form\TagsType), applied
 * before Symfony UX Autocomplete creates it. Placed before the autocomplete controller on the
 * <select>, so it listens when the `autocomplete:pre-connect` event fires:
 *   <select data-controller="tag-field symfony--ux-autocomplete--autocomplete"
 *           data-action="autocomplete:pre-connect->tag-field#preConnect
 *                        autocomplete:before-reset->tag-field#beforeReset
 *                        autocomplete:connect->tag-field#connected">
 * - keeps the focus in the field after a tag is created: the new <option> makes UX Autocomplete
 *   rebuild Tom Select (resetTomSelect), which would otherwise drop the focus on <body> and stop
 *   the user from typing the next tag;
 * - the "Créer le tag …" entry gets role="option": Tom Select marks it aria-selected when
 *   highlighted, which is only valid on an option, and the listbox then has an option child;
 * - the cross removing a chosen tag gets a French name.
 */
export default class extends Controller {
    preConnect(event) {
        const { options } = event.detail;
        const renderCreate = options.render.option_create;

        options.render.option_create = (data, escape) => {
            const html = renderCreate(data, escape);

            return html.replace('<div class="create"', '<div class="create" role="option"');
        };
        if (options.plugins?.remove_button) {
            options.plugins.remove_button = { title: 'Retirer ce tag' };
        }
    }

    beforeReset(event) {
        this.refocus = event.detail.tomSelect.isFocused;
    }

    connected(event) {
        if (this.refocus) {
            this.refocus = false;
            event.detail.tomSelect.focus();
        }
    }
}
