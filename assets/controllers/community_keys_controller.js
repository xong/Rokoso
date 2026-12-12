import { Controller } from '@hotwired/stimulus';
import * as Turbo from '@hotwired/turbo';

/*
 * Tastenkürzel auf allen Forenseiten (wie Discourse): ? zeigt die Übersicht, / springt in die Suche,
 * g und ein Buchstabe öffnet eine Liste. Die Ziele stehen als Links mit data-keys im Dialog,
 * die Kürzel im Thema (j/k, r, l …) behandelt community_topic_controller.js.
 */
export default class extends Controller {
    static targets = ['dialog', 'search', 'button'];

    connect() {
        this.reveal();
    }

    /* Ohne JavaScript gibt es keine Kürzel, also auch keinen Knopf dafür; nach dem Morphen erneut */
    reveal() {
        this.buttonTargets.forEach((button) => (button.hidden = false));
    }

    disconnect() {
        clearTimeout(this.prefixTimer);
    }

    key(event) {
        if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }
        if (event.target instanceof Element && event.target.closest('input, textarea, select, [contenteditable], [role="slider"], dialog')) {
            return;
        }
        if (this.prefix) {
            if (['Shift', 'CapsLock'].includes(event.key)) {
                return;
            }
            // die zweite Taste gehört zum Sprung, auch wenn es kein Ziel gibt (sonst „g l“ = Like im Thema);
            // deshalb hört der Controller in der Capture-Phase vor community-topic zu
            this.prefix = false;
            clearTimeout(this.prefixTimer);
            event.preventDefault();
            const link = this.hasDialogTarget ? this.dialogTarget.querySelector(`a[data-keys="g ${CSS.escape(event.key)}"]`) : null;
            if (link) {
                Turbo.visit(link.href);
            }
            return;
        }
        switch (event.key) {
            case '?':
                this.open();
                break;
            case '/':
                if (!this.hasSearchTarget) {
                    return;
                }
                this.searchTarget.focus();
                this.searchTarget.select();
                break;
            case 'g':
                this.prefix = true;
                this.prefixTimer = setTimeout(() => (this.prefix = false), 1500);
                break;
            default:
                return;
        }
        event.preventDefault();
    }

    open() {
        if (this.hasDialogTarget && !this.dialogTarget.open) {
            this.dialogTarget.showModal();
        }
    }

    backdrop(event) {
        if (event.target === this.dialogTarget) {
            this.dialogTarget.close();
        }
    }
}
