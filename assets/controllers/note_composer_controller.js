import { Controller } from '@hotwired/stimulus';

/*
 * Note composer at the top of the notes timeline (templates/project/_notes.html.twig): a dashed
 * "Ajouter une note…" card that opens the form in place. Cancel or Escape closes it again and keeps
 * what was typed, so reopening resumes the draft. Without JavaScript the form is simply shown; it
 * also stays open after a validation error (`open` value).
 */
export default class extends Controller {
    static targets = ['trigger', 'form', 'cancel'];
    static values = { open: Boolean };

    connect() {
        this.cancelTarget.hidden = false;
        this.show(this.openValue, false);
    }

    open() {
        this.show(true, true);
    }

    close() {
        this.show(false, true);
    }

    show(open, moveFocus) {
        this.formTarget.hidden = !open;
        this.triggerTarget.hidden = open;
        this.triggerTarget.setAttribute('aria-expanded', String(open));
        if (!moveFocus) {
            return;
        }
        if (open) {
            // The editor (lazy rich-text controller) may still be loading: fall back on the textarea
            (this.formTarget.querySelector('.ProseMirror') ?? this.formTarget.querySelector('textarea'))?.focus();
        } else {
            this.triggerTarget.focus();
        }
    }
}
