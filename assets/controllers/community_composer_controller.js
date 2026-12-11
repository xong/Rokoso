import { Controller } from '@hotwired/stimulus';

/*
 * Antwortfeld im Forum (wie Discourse): „Antworten“ und „Zitieren“ füllen das Feld unten auf der Seite,
 * statt die Seite neu zu laden; markierter Text in einem Beitrag lässt sich gezielt zitieren.
 * Ohne JavaScript funktionieren dieselben Links über ?antwort=N bzw. ?zitat=N.
 */
export default class extends Controller {
    static targets = ['form', 'body', 'replyTo', 'replyInfo', 'replyLabel', 'quoteButton', 'text'];
    static values = { replyLabel: String };

    connect() {
        this.selection = null;
        this.onSelection = () => this.checkSelection();
        document.addEventListener('selectionchange', this.onSelection);
    }

    disconnect() {
        document.removeEventListener('selectionchange', this.onSelection);
    }

    reply(event) {
        if (!this.hasBodyTarget) {
            return;
        }
        event.preventDefault();
        const { number, name } = event.params;
        this.setReply(number, name);
        this.focusBody();
    }

    quote(event) {
        if (!this.hasBodyTarget) {
            return;
        }
        event.preventDefault();
        const { number, full } = event.params;
        this.setReply(number, '');
        this.insert(full);
    }

    /* Mausklick auf „Zitieren“ soll die Textauswahl nicht aufheben */
    keep(event) {
        event.preventDefault();
    }

    quoteSelection() {
        if (!this.selection || !this.hasBodyTarget) {
            return;
        }
        const { number, header, text } = this.selection;
        const lines = text.trim().split('\n').map((line) => `> ${line}`);
        this.setReply(number, '');
        this.insert(`${header}\n${lines.join('\n')}`);
        this.hideQuoteButton();
        window.getSelection()?.removeAllRanges();
    }

    clearReply() {
        if (this.hasReplyToTarget) {
            this.replyToTarget.value = '';
        }
        if (this.hasReplyInfoTarget) {
            this.replyInfoTarget.hidden = true;
        }
        this.focusBody();
    }

    setReply(number, name) {
        if (this.hasReplyToTarget) {
            this.replyToTarget.value = String(number);
        }
        if (this.hasReplyInfoTarget && this.hasReplyLabelTarget) {
            const label = this.replyLabelValue || '#%number%';
            this.replyLabelTarget.textContent = label.replace('%number%', String(number)).replace('%name%', name || `#${number}`);
            this.replyInfoTarget.hidden = false;
        }
    }

    insert(markdown) {
        const input = this.bodyTarget;
        const before = input.value.trimEnd();
        input.value = `${before}${before ? '\n\n' : ''}${markdown}\n\n`;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        this.focusBody(true);
    }

    focusBody(toEnd = false) {
        const input = this.bodyTarget;
        input.scrollIntoView({ block: 'center', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        input.focus({ preventScroll: true });
        if (toEnd) {
            input.setSelectionRange(input.value.length, input.value.length);
        }
    }

    checkSelection() {
        if (!this.hasQuoteButtonTarget || !this.hasBodyTarget) {
            return;
        }
        const selection = window.getSelection();
        if (!selection || selection.isCollapsed || selection.rangeCount === 0) {
            // Fokus auf dem Knopf (Tastatur) hebt die Auswahl auf – Knopf dann nicht verstecken
            if (document.activeElement !== this.quoteButtonTarget) {
                this.hideQuoteButton();
            }
            return;
        }
        const range = selection.getRangeAt(0);
        const text = this.textTargets.find((element) => element.contains(range.commonAncestorContainer));
        const content = selection.toString();
        if (!text || content.trim() === '') {
            this.hideQuoteButton();
            return;
        }
        this.selection = { number: text.dataset.number, header: text.dataset.header, text: content };
        const rect = range.getBoundingClientRect();
        const button = this.quoteButtonTarget;
        button.hidden = false;
        const top = rect.top > 48 ? rect.top - button.offsetHeight - 8 : rect.bottom + 8;
        const left = Math.min(Math.max(8, rect.left), window.innerWidth - button.offsetWidth - 8);
        button.style.top = `${top}px`;
        button.style.left = `${left}px`;
    }

    hideQuoteButton() {
        if (this.hasQuoteButtonTarget) {
            this.quoteButtonTarget.hidden = true;
        }
        this.selection = null;
    }
}
