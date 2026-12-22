import { Controller } from '@hotwired/stimulus';
import * as Turbo from '@hotwired/turbo';

/*
 * Klick auf eine freie Stelle der Zeitleiste legt dort einen Termin an (auf halbe Stunden gerundet). Eine Vorschau zeigt,
 * welche Uhrzeit gemeint ist. Mit der Tastatur geht dasselbe über „Neuer Termin“ in der Kopfzeile.
 */
const STEP = 30;

export default class extends Controller {
    static targets = ['column', 'preview'];
    static values = { hour: Number };

    move(event) {
        const column = this.free(event);
        if (!column || event.pointerType === 'touch') {
            this.leave();
            return;
        }
        const minutes = this.minutes(event, column);
        const preview = this.previewTarget;
        if (preview.parentElement !== column) {
            column.append(preview);
        }
        preview.style.top = `${(minutes * this.hourValue) / 60}px`;
        preview.textContent = `+ ${this.time(minutes)}`;
        preview.hidden = false;
    }

    leave() {
        if (this.hasPreviewTarget) {
            this.previewTarget.hidden = true;
        }
    }

    create(event) {
        const column = this.free(event);
        if (!column) {
            return;
        }
        const url = new URL(column.dataset.newUrl, window.location.href);
        url.searchParams.set('time', this.time(this.minutes(event, column)));
        Turbo.visit(url.toString());
    }

    // Spalte unter dem Zeiger, außer über einem Termin
    free(event) {
        const column = event.target.closest('[data-calendar-slots-target="column"]');

        return event.target.closest('a') ? null : column;
    }

    minutes(event, column) {
        const raw = ((event.clientY - column.getBoundingClientRect().top) / this.hourValue) * 60;

        return Math.min(24 * 60 - STEP, Math.max(0, Math.floor(raw / STEP) * STEP));
    }

    time(minutes) {
        return `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
    }
}
