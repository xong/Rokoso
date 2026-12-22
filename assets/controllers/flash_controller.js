import { Controller } from '@hotwired/stimulus';

/*
 * Blendet Kurzmeldungen nach einigen Sekunden aus (nicht, solange Maus oder Fokus darin sind).
 * ping: URL, die danach per POST angestoßen wird (Versand nach "Senden rückgängig");
 * result: URL, die anschließend sagt, wie der Versand ausgegangen ist (204 = läuft noch).
 */
export default class extends Controller {
    static values = { delay: { type: Number, default: 6000 }, ping: String, result: String };

    connect() {
        this.start();
        this.element.addEventListener('mouseenter', this.stop);
        this.element.addEventListener('focusin', this.stop);
        this.element.addEventListener('mouseleave', this.start);
        this.element.addEventListener('focusout', this.start);
    }

    disconnect() {
        this.stop();
    }

    start = () => {
        this.stop();
        if (this.element.querySelector('[data-flash-keep]')) {
            return; // Fehler bleiben stehen, bis sie jemand schließt
        }
        this.timeout = setTimeout(() => {
            if (this.pingValue) {
                this.deliver();
            } else {
                this.element.remove();
            }
        }, this.delayValue);
    };

    stop = () => {
        clearTimeout(this.timeout);
    };

    /** Stößt den Versand an und zeigt das Ergebnis, solange die Seite offen ist (sonst meldet ein Fehler sich über die Glocke). */
    async deliver() {
        const { pingValue: ping, resultValue: result } = this;
        this.pingValue = '';
        this.element.replaceChildren();
        await wait(1500);
        await fetch(ping, { method: 'POST' }).catch(() => {});
        // der Mailserver darf sich Zeit lassen: in wachsenden Abständen nachfragen
        for (const pause of result ? [500, 1500, 3000, 5000, 10000, 20000] : []) {
            await wait(pause);
            if (!this.element.isConnected) {
                return;
            }
            const response = await fetch(result, { credentials: 'same-origin' }).catch(() => null);
            if (response?.status === 200 && !response.redirected) {
                this.element.innerHTML = await response.text();
                this.delayValue = 6000;
                this.start();
                return;
            }
            if (response && response.status !== 204) {
                break;
            }
        }
        this.element.remove();
    }

    dismiss(event) {
        event.currentTarget.closest('div.pointer-events-auto')?.remove();
        if (!this.element.querySelector('.pointer-events-auto')) {
            this.element.remove();
        }
    }
}

function wait(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
}
