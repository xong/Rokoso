import { Controller } from '@hotwired/stimulus';

/*
 * Auswahlfeld, dessen Optionen URLs sind: Wechsel öffnet die gewählte Seite (Kategorie im Forum).
 */
export default class extends Controller {
    go(event) {
        const url = event.target.value;
        if (!url) {
            return;
        }
        if (window.Turbo) {
            window.Turbo.visit(url);
        } else {
            window.location.href = url;
        }
    }
}
