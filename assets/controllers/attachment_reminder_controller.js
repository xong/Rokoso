import { Controller } from '@hotwired/stimulus';
import { splitMail } from '../mail_text.js';

/*
 * „Anhang vergessen?“: Der eigene Text spricht von einem Anhang, es ist aber keine Datei ausgewählt → vor dem Senden
 * nachfragen. Muss vor anderen submit-Aktionen in data-action stehen; „Als Entwurf speichern“ fragt nicht.
 */
const MENTIONS = /(?<!\p{L})(?:anhang|anhänge|anhängen|angehängt\p{L}*|anbei|beigefügt\p{L}*|beiliegend\p{L}*|anlagen?:|(?:in der|als|siehe|s\.) anlage)(?!\p{L})/iu;
const CHOSEN = [
    'input[name="keep_files[]"]:checked',
    'input[name*="[shelfItems]"]:checked',
    'input[name*="[storedFiles]"]:checked',
    'input[name$="[keepAttachments]"]:checked',
].join(',');

export default class extends Controller {
    static targets = ['text'];
    static values = { question: String };

    check(event) {
        if (event.submitter?.name === 'save_draft') {
            return;
        }
        const text = splitMail(this.textTarget.value).own.replace(/^>.*$/gm, '');
        // ein zweites Absenden desselben Textes (autosave wartet erst den Entwurf ab) fragt nicht noch einmal
        if (text === this.confirmed || !MENTIONS.test(text) || this.hasFiles()) {
            return;
        }
        // eslint-disable-next-line no-alert
        if (window.confirm(this.questionValue)) {
            this.confirmed = text;
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        this.element.querySelector('input[type="file"]')?.focus();
    }

    hasFiles() {
        return this.element.querySelector(CHOSEN) !== null
            || [...this.element.querySelectorAll('input[type="file"]')].some((input) => input.files.length > 0);
    }
}
