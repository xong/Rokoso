import { Controller } from '@hotwired/stimulus';

/* Setzt alle Radiogruppen, die noch auf „offen“ (leerer Wert) stehen, auf den Wert des Knopfs – z. B. „Übrige anwesend“. */
export default class extends Controller {
    fill({ params: { value } }) {
        this.element.querySelectorAll('input[type="radio"][value=""]:checked').forEach((open) => {
            const option = [...this.element.querySelectorAll('input[type="radio"]')].find((radio) => radio.name === open.name && radio.value === value);
            if (option) {
                option.checked = true;
                option.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
    }
}
