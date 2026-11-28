/* stimulusFetch: 'lazy' */
import { Controller } from '@hotwired/stimulus';
import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';

/*
 * Rich text editor (Tiptap) on a <textarea>, rendered by the `rich_text_widget` block of
 * templates/form/cairn_theme.html.twig (e.g. the notes of a project):
 *   <div data-controller="rich-text">
 *     <div role="toolbar" hidden data-rich-text-target="toolbar">
 *       <button data-rich-text-target="button" data-command="bold" data-action="rich-text#run …">
 *     </div>
 *     <div data-rich-text-target="editor"></div>
 *     <textarea data-rich-text-target="input"></textarea>
 *   </div>
 * The <textarea> stays the submitted field: it is hidden and receives the HTML on each change
 * (empty when the editor is). Without JavaScript, it is used as is (plain text). The server
 * sanitizes the HTML anyway (`app.rich_text` sanitizer).
 *
 * Loaded lazily (comment above, @symfony/reprise): Tiptap is only downloaded on pages with an
 * editor.
 *
 * Accessibility: the editor is a labelled multiline textbox (same label, help and errors as the
 * <textarea>); the toolbar follows the ARIA toolbar pattern (one Tab stop, arrow keys between
 * buttons, aria-pressed for active formatting). Ctrl+Enter submits the form.
 */
const escapeHtml = (text) =>
    text.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;');

export default class extends Controller {
    static targets = ['toolbar', 'button', 'editor', 'input'];

    connect() {
        const input = this.inputTarget;
        const label = input.id ? document.querySelector(`label[for="${CSS.escape(input.id)}"]`) : null;
        if (label && !label.id) {
            label.id = `${input.id}_label`;
        }

        this.editor = new Editor({
            element: this.editorTarget,
            extensions: [
                StarterKit.configure({
                    heading: false,
                    codeBlock: false,
                    horizontalRule: false,
                    // No empty paragraph stored at the end of every note
                    trailingNode: false,
                    link: {
                        openOnClick: false,
                        autolink: true,
                        defaultProtocol: 'https',
                        protocols: ['mailto', 'tel'],
                        HTMLAttributes: { rel: 'noopener noreferrer', target: '_blank' },
                    },
                }),
            ],
            content: this.initialContent(input.value),
            autofocus: input.autofocus ? 'end' : false,
            editorProps: {
                attributes: {
                    class: 'rich-text px-3 py-2 text-ink outline-none',
                    style: `min-height: ${1.5 * Math.max(Number(input.rows) || 3, 2) + 1}rem`,
                    role: 'textbox',
                    'aria-multiline': 'true',
                    ...(label ? { 'aria-labelledby': label.id } : {}),
                    ...(input.getAttribute('aria-describedby')
                        ? { 'aria-describedby': input.getAttribute('aria-describedby') }
                        : {}),
                    ...(input.getAttribute('aria-invalid') ? { 'aria-invalid': 'true' } : {}),
                },
                handleKeyDown: (view, event) => {
                    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                        input.form?.requestSubmit();

                        return true;
                    }

                    return false;
                },
            },
            onUpdate: () => this.sync(),
            onTransaction: () => this.refreshButtons(),
        });

        this.focusEditor = (event) => {
            event.preventDefault();
            this.editor.commands.focus();
        };
        this.label = label;
        label?.addEventListener('click', this.focusEditor);

        input.hidden = true;
        this.toolbarTarget.hidden = false;
        this.element.dataset.ready = '';
        this.refreshButtons();
    }

    disconnect() {
        this.label?.removeEventListener('click', this.focusEditor);
        this.editor?.destroy();
        this.editor = null;
        this.inputTarget.hidden = false;
        this.toolbarTarget.hidden = true;
        delete this.element.dataset.ready;
    }

    /**
     * A mouse click on a toolbar button leaves the focus (and the selection) in the editor, so the
     * next keystroke goes to the text; keyboard users still reach the toolbar with Tab.
     */
    keepEditorFocus(event) {
        event.preventDefault();
    }

    /** Toolbar button: toggles its formatting on the selection */
    run(event) {
        const command = event.currentTarget.dataset.command;
        const chain = this.editor.chain().focus();

        switch (command) {
            case 'bold':
                chain.toggleBold().run();
                break;
            case 'italic':
                chain.toggleItalic().run();
                break;
            case 'bulletList':
                chain.toggleBulletList().run();
                break;
            case 'orderedList':
                chain.toggleOrderedList().run();
                break;
            case 'blockquote':
                chain.toggleBlockquote().run();
                break;
            case 'link':
                this.toggleLink();
                break;
        }
    }

    /** Arrow keys, Home and End move between the toolbar buttons (a single Tab stop) */
    moveFocus(event) {
        const buttons = this.buttonTargets;
        const index = buttons.indexOf(event.currentTarget);
        const next = {
            ArrowRight: (index + 1) % buttons.length,
            ArrowLeft: (index - 1 + buttons.length) % buttons.length,
            Home: 0,
            End: buttons.length - 1,
        }[event.key];

        if (next === undefined) {
            return;
        }
        event.preventDefault();
        buttons.forEach((button, i) => (button.tabIndex = i === next ? 0 : -1));
        buttons[next].focus();
    }

    toggleLink() {
        if (this.editor.isActive('link')) {
            this.editor.chain().focus().extendMarkRange('link').unsetLink().run();

            return;
        }

        const href = window.prompt('Adresse du lien (https://…, mailto:…)')?.trim();
        if (!href) {
            this.editor.commands.focus();

            return;
        }

        if (this.editor.state.selection.empty) {
            this.editor
                .chain()
                .focus()
                .insertContent({ type: 'text', text: href, marks: [{ type: 'link', attrs: { href } }] })
                .run();
        } else {
            this.editor.chain().focus().extendMarkRange('link').setLink({ href }).run();
        }
    }

    sync() {
        this.inputTarget.value = this.editor.isEmpty ? '' : this.editor.getHTML();
    }

    refreshButtons() {
        if (!this.editor) {
            return;
        }
        this.buttonTargets.forEach((button) => {
            button.setAttribute('aria-pressed', String(this.editor.isActive(button.dataset.command)));
        });
    }

    /** Plain text (notes written before the editor, or sent without JavaScript) becomes paragraphs */
    initialContent(value) {
        // Same rule as App\Text\RichText::isPlainText(): one of the editor's tags means HTML
        if (
            value.trim() === '' ||
            /<\/?(?:p|br|strong|em|u|s|ul|ol|li|blockquote|code|a)(?:\s[^>]*)?\/?>/i.test(value)
        ) {
            return value;
        }

        return value
            .replaceAll('\r\n', '\n')
            .split(/\n{2,}/)
            .map((paragraph) => `<p>${escapeHtml(paragraph.trim()).replaceAll('\n', '<br>')}</p>`)
            .join('');
    }
}
