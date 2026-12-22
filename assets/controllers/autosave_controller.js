import { Controller } from '@hotwired/stimulus';
import { afterMorph } from '../after_morph.js';
import { generateCsrfHeaders, generateCsrfToken, removeCsrfToken } from './csrf_protection_controller.js';

/*
 * Speichert das Formular nach kurzer Pause als Entwurf (ohne neue Dateien).
 * Vor dem Absenden wird ein laufendes Speichern abgewartet, damit kein doppelter Entwurf entsteht.
 */
export default class extends Controller {
    static targets = ['status', 'draft'];
    static values = { saved: String, failed: String, delay: { type: Number, default: 2000 } };

    connect() {
        this.timer = null;
        this.pending = null;
        this.dirty = false;
        this.submitting = false;
        // Senden abgelehnt (Formularfehler): der Entwurf wird weiter gesichert
        this.stopMorph = afterMorph(() => { this.submitting = false; });
    }

    disconnect() {
        this.stopMorph();
        clearTimeout(this.timer);
    }

    changed(event) {
        if (['file', 'hidden'].includes(event.target.type) || this.submitting) {
            return;
        }
        this.dirty = true;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.save(), this.delayValue);
    }

    async save() {
        clearTimeout(this.timer);
        if (this.pending) {
            await this.pending;
        }
        if (!this.dirty || this.submitting) {
            return;
        }
        this.dirty = false;
        this.pending = this.send().finally(() => {
            this.pending = null;
        });
        await this.pending;
    }

    async send() {
        // doppelt abgesicherter CSRF-Token wie beim normalen Absenden – sonst lehnt Symfony ab, sobald die Sitzung ihn kennt
        generateCsrfToken(this.element);
        const data = new FormData(this.element);
        for (const [name, value] of [...data.entries()]) {
            if (value instanceof File) {
                data.delete(name);
            }
        }
        try {
            const response = await fetch(this.element.action || window.location.href, {
                method: 'POST',
                body: data,
                headers: { 'X-Autosave': '1', Accept: 'application/json', ...generateCsrfHeaders(this.element) },
            });
            if (!response.ok) {
                throw new Error(String(response.status));
            }
            const { id } = await response.json();
            this.draftTarget.value = id;
            const url = new URL(window.location.href);
            url.search = `?draft=${id}`;
            window.history.replaceState(window.history.state, '', url);
            const time = new Date().toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });
            this.statusTarget.textContent = this.savedValue.replace('%time%', time);
        } catch {
            this.statusTarget.textContent = this.failedValue;
        } finally {
            removeCsrfToken(this.element);
        }
    }

    async submit(event) {
        if (this.submitting) {
            return;
        }
        clearTimeout(this.timer);
        if (!this.pending) {
            this.submitting = true;
            return;
        }
        // erst den laufenden Entwurf abwarten (er vergibt die Entwurfs-ID), dann erneut absenden
        event.preventDefault();
        event.stopImmediatePropagation();
        const submitter = event.submitter;
        await this.pending;
        this.submitting = true;
        this.element.requestSubmit(submitter);
    }
}
