import { Controller } from '@hotwired/stimulus';

/*
 * "Ajouter un contact" dialog of a project page (templates/project/_contacts.html.twig), in two
 * steps:
 * - search: filters the client's contacts that can be added, as you type (no request); a click,
 *   or Enter for the first match, submits the contact and the page comes back with it on the
 *   project;
 * - create: "Créer « … » comme nouveau contact" opens the short form, first and last name taken
 *   from the search; "Retour" goes back.
 * Without JavaScript both steps are shown. After a validation error, the page opens the dialog
 * on the create step (`step` value).
 */
export default class extends Controller {
    static targets = [
        'searchStep',
        'createStep',
        'query',
        'item',
        'noMatch',
        'createButton',
        'createLabel',
        'firstName',
        'lastName',
        'back',
    ];
    static values = { step: { type: String, default: 'search' } };

    connect() {
        this.createButtonTarget.hidden = false;
        this.backTarget.hidden = false;
        this.showStep(this.stepValue, false);
        this.filter();
    }

    filter() {
        const query = this.normalize(this.queryTarget.value);
        let visible = 0;
        this.itemTargets.forEach((item) => {
            const match = query === '' || this.normalize(item.dataset.search).includes(query);
            item.hidden = !match;
            visible += match ? 1 : 0;
        });
        if (this.itemTargets.length > 0) {
            this.noMatchTarget.hidden = visible > 0;
        }
        const typed = this.queryTarget.value.trim();
        this.createLabelTarget.textContent =
            typed === '' ? 'Créer un nouveau contact' : `Créer « ${typed} » comme nouveau contact`;
    }

    /** Enter in the search field: adds the first match, or goes to creation when there is none */
    pickFirst(event) {
        event.preventDefault();
        const first = this.itemTargets.find((item) => !item.hidden);
        if (first) {
            first.querySelector('button').click();
        } else {
            this.create();
        }
    }

    create() {
        const words = this.queryTarget.value.trim().split(/\s+/).filter(Boolean);
        if (words.length > 0 && this.lastNameTarget.value === '' && this.firstNameTarget.value === '') {
            // "Jeanne Martin": first name Jeanne, last name Martin; a single word is the last name
            this.lastNameTarget.value = words.length > 1 ? words.slice(1).join(' ') : words[0];
            this.firstNameTarget.value = words.length > 1 ? words[0] : '';
        }
        this.showStep('create', true);
    }

    back() {
        this.showStep('search', true);
    }

    showStep(step, moveFocus) {
        this.searchStepTarget.hidden = step !== 'search';
        this.createStepTarget.hidden = step !== 'create';
        // The separator between the steps is only needed when both show (without JavaScript)
        this.createStepTarget.classList.remove('border-t', 'pt-4');
        if (moveFocus) {
            (step === 'create' ? this.firstNameTarget : this.queryTarget).focus();
        }
    }

    normalize(text) {
        return (text ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
    }
}
