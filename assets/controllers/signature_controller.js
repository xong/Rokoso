import { Controller } from '@hotwired/stimulus';
import { joinMail, splitMail } from '../mail_text.js';

/*
 * Tauscht beim Wechsel des Absenders die Signatur im Text aus (Block nach "-- ", über dem Zitat).
 */
export default class extends Controller {
    static targets = ['account', 'input'];
    static values = { signatures: Object };

    connect() {
        this.current = this.accountTarget.value;
    }

    swap() {
        const previous = this.signaturesValue[this.current] ?? '';
        const next = this.signaturesValue[this.accountTarget.value] ?? '';
        this.current = this.accountTarget.value;
        if (previous === next) {
            return;
        }
        const normalize = (text) => text.replace(/\r\n/g, '\n').trimEnd();
        const input = this.inputTarget;
        const mail = splitMail(input.value);
        // von Hand geänderte Signatur: nicht überschreiben
        if (mail.signature !== '' && mail.signature !== normalize(previous)) {
            return;
        }
        input.value = joinMail({ ...mail, signature: normalize(next) });
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }
}
