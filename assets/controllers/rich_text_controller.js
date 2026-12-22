import { Controller } from '@hotwired/stimulus';

/*
 * Formatierter Editor (WYSIWYG, TipTap) über einem Markdown-Textfeld.
 *
 * Das Textfeld bleibt im Formular und ist die Quelle der Wahrheit: Der Editor schreibt bei jeder Änderung Markdown
 * hinein und löst "input" aus (Entwürfe, Sicherung, Erwähnungen, Vorschau arbeiten unverändert weiter). Setzt anderer
 * Code den Wert und löst "input" aus (Zitat, Bild, Entwurf), übernimmt der Editor ihn.
 *
 * Andere Controller sprechen den Editor über `textarea.richText` an (Werkzeugleiste, Erwähnungen, Bilder).
 * Mit dem Umschalter wechselt man zum reinen Markdown-Text; die Wahl merkt sich der Browser.
 */
const MODE_KEY = 'rich-text-mode';
// Was der Editor nicht kennt und beim Schreiben verlieren würde: Tabellen, Überschriften außer ## und ###, Aufgabenlisten, Fußnoten.
// Solcher Text bleibt im Markdown-Textfeld.
const UNSUPPORTED = /^\s*\|.*\|\s*$|^\s{0,3}#(?:#{3,5})?\s|^\s*[-*+]\s+\[[ xX]\]\s|^\[\^[^\]]+\]:|^.+\n(?:=+|-{2,})\s*$/m;
// TipTap ist ein eigenes Bündel (build/editor.js, Adresse mit Hash vom Server) und wird nur auf Seiten mit Editor geladen
let editorModule = null;
const loadEditor = (url) => {
    editorModule ??= import(url);
    return editorModule;
};

export default class extends Controller {
    static targets = ['input', 'toggle'];
    static values = { module: String, rich: String, richTitle: String, plain: String, plainTitle: String, linkPrompt: String };

    connect() {
        this.input = this.inputTarget;
        this.input.richText = this.api();
        this.onInput = () => this.external();
        this.onFocus = () => this.editor?.commands.focus(this.editor.isFocused ? null : 'end');
        this.onMorph = () => this.refresh();
        this.input.addEventListener('input', this.onInput);
        this.input.addEventListener('focus', this.onFocus);
        // Turbo-Morphing setzt Textfeld und Editor-Hülle auf den Stand vom Server zurück
        document.addEventListener('turbo:morph', this.onMorph);
        if (this.mode() === 'rich') {
            this.build();
        }
        this.updateToggle();
    }

    disconnect() {
        this.input.removeEventListener('input', this.onInput);
        this.input.removeEventListener('focus', this.onFocus);
        document.removeEventListener('turbo:morph', this.onMorph);
        this.destroy();
        delete this.input.richText;
    }

    toggle() {
        if (this.loading) {
            return;
        }
        const rich = !this.editor;
        try {
            window.localStorage.setItem(MODE_KEY, rich ? 'rich' : 'plain');
        } catch {
            // ohne Speicher gilt die Wahl nur für diese Seite
        }
        if (rich) {
            this.build().then(() => this.editor?.commands.focus('end'));
        } else {
            this.destroy();
            this.input.focus();
        }
        this.updateToggle();
    }

    mode() {
        try {
            return window.localStorage.getItem(MODE_KEY) === 'plain' ? 'plain' : 'rich';
        } catch {
            return 'rich';
        }
    }

    async build() {
        if (this.editor || this.loading) {
            return;
        }
        if (UNSUPPORTED.test(this.input.value)) {
            this.updateToggle();

            return;
        }
        this.loading = true;
        let module;
        try {
            module = await loadEditor(this.moduleValue);
        } catch {
            // ohne Editor bleibt das Textfeld; beim nächsten Mal neu versuchen
            editorModule = null;
            return;
        } finally {
            this.loading = false;
        }
        if (this.editor || !this.element.isConnected || !this.input.isConnected) {
            return;
        }
        const input = this.input;
        this.mount = document.createElement('div');
        this.mount.className = 'rich-text';
        input.after(this.mount);
        input.classList.add('rich-text-source');
        input.tabIndex = -1;
        input.setAttribute('aria-hidden', 'true');
        this.lastMarkdown = input.value;

        const label = input.id ? document.querySelector(`label[for="${input.id}"]`) : null;
        if (label && !label.id) {
            label.id = `${input.id}_label`;
        }
        const attributes = {
            class: `input markdown rich-text-content ${input.rows > 5 ? 'min-h-48' : 'min-h-28'}`,
            role: 'textbox',
            'aria-multiline': 'true',
        };
        if (label) attributes['aria-labelledby'] = label.id;
        if (input.getAttribute('aria-describedby')) attributes['aria-describedby'] = input.getAttribute('aria-describedby');
        if (input.required) attributes['aria-required'] = 'true';

        const hadFocus = document.activeElement === input;
        this.editor = module.createEditor({
            element: this.mount,
            markdown: input.value,
            placeholder: input.placeholder || '',
            attributes,
            handlers: {
                keyDown: (event) => this.forwardKey(event),
                files: (transfer) => this.forwardFiles(transfer),
                update: () => this.sync(),
                transaction: () => this.markActive(),
                blur: () => input.dispatchEvent(new FocusEvent('blur')),
            },
        });
        this.updateToggle();
        if (hadFocus) {
            this.editor.commands.focus('end');
        }
    }

    // Werkzeugleiste zeigt, welche Formatierung an der Cursorposition gilt
    markActive() {
        this.element.querySelectorAll('[data-rich-format]').forEach((button) => {
            if (this.editor) {
                button.setAttribute('aria-pressed', this.editor.isActive(button.dataset.richFormat) ? 'true' : 'false');
            } else {
                button.removeAttribute('aria-pressed');
            }
        });
    }

    destroy() {
        this.editor?.destroy();
        this.editor = null;
        this.mount?.remove();
        this.mount = null;
        this.input.classList.remove('rich-text-source');
        this.input.removeAttribute('tabindex');
        this.input.removeAttribute('aria-hidden');
        this.markActive();
    }

    refresh() {
        if (!this.editor) {
            return;
        }
        if (!this.mount.isConnected || !this.input.classList.contains('rich-text-source')) {
            this.destroy();
            this.build();
        } else if (this.input.value !== this.lastMarkdown) {
            this.external();
        }
    }

    // Editor → Textfeld
    sync() {
        const markdown = this.editor.isEmpty ? '' : this.editor.getMarkdown();
        if (markdown === this.lastMarkdown) {
            return;
        }
        this.lastMarkdown = markdown;
        this.input.value = markdown;
        this.input.dispatchEvent(new Event('input', { bubbles: true }));
    }

    // Textfeld → Editor (Wert von außen gesetzt)
    external() {
        if (!this.editor || this.input.value === this.lastMarkdown) {
            return;
        }
        this.lastMarkdown = this.input.value;
        this.editor.commands.setContent(this.input.value, { contentType: 'markdown', emitUpdate: false });
    }

    // Tasten auch an die Aktionen am Textfeld geben (Erwähnungen, Strg+Enter, Esc …); wer sie behandelt, verhindert den Standard
    forwardKey(event) {
        const copy = new KeyboardEvent('keydown', {
            key: event.key, code: event.code, ctrlKey: event.ctrlKey, metaKey: event.metaKey,
            shiftKey: event.shiftKey, altKey: event.altKey, repeat: event.repeat, bubbles: true, cancelable: true,
        });
        this.input.dispatchEvent(copy);

        return copy.defaultPrevented;
    }

    // Bilder beim Einfügen und Ablegen hochladen lassen (markdown-editor)
    forwardFiles(transfer) {
        const files = Array.from(transfer?.files ?? []).filter((file) => file.type.startsWith('image/'));
        if (files.length === 0) {
            return false;
        }
        this.input.dispatchEvent(new CustomEvent('rich-text:files', { bubbles: true, detail: { files } }));

        return true;
    }

    updateToggle() {
        if (!this.hasToggleTarget) {
            return;
        }
        const rich = Boolean(this.editor);
        // Text, den der Editor verändern würde: kein Umschalter, der nichts bewirkt
        this.toggleTarget.hidden = !rich && UNSUPPORTED.test(this.input.value);
        this.toggleTarget.textContent = rich ? this.plainValue : this.richValue;
        this.toggleTarget.title = rich ? this.plainTitleValue : this.richTitleValue;
    }

    api() {
        return {
            active: () => Boolean(this.editor),
            focus: () => this.editor?.commands.focus(),
            textBeforeCaret: () => {
                const { $from } = this.editor.state.selection;
                return $from.parent.textBetween(0, $from.parentOffset, '\n', '\ufffc');
            },
            replaceBeforeCaret: (length, text) => {
                const { from } = this.editor.state.selection;
                this.editor.chain().focus().insertContentAt({ from: from - length, to: from }, text).run();
            },
            insertMarkdown: (markdown) => {
                this.editor.chain().focus().insertContent(markdown, { contentType: 'markdown' }).run();
            },
            format: (name) => this.format(name),
        };
    }

    format(name) {
        const chain = this.editor.chain().focus();
        switch (name) {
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
            case 'heading':
                chain.toggleHeading({ level: 2 }).run();
                break;
            case 'blockquote':
                chain.toggleBlockquote().run();
                break;
            case 'link': {
                const previous = this.editor.getAttributes('link').href ?? 'https://';
                // eslint-disable-next-line no-alert
                const href = window.prompt(this.linkPromptValue, previous);
                if (href === null) {
                    chain.run();
                } else if (href.trim() === '' || href.trim() === 'https://') {
                    chain.extendMarkRange('link').unsetLink().run();
                } else if (this.editor.state.selection.empty && !this.editor.isActive('link')) {
                    chain.insertContent({ type: 'text', text: href.trim(), marks: [{ type: 'link', attrs: { href: href.trim() } }] }).run();
                } else {
                    chain.extendMarkRange('link').setLink({ href: href.trim() }).run();
                }
                break;
            }
            default:
                chain.run();
        }
    }
}
