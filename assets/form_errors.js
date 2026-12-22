/*
 * Nach einem abgelehnten Formular (422) zum ersten fehlerhaften Feld springen: aufklappen, ins Bild holen, fokussieren.
 * Turbo behält beim Morphing die Scrollposition – ohne das bleibt die Meldung weiter oben unbemerkt.
 */
const CONTROLS = 'input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), button';

const visible = (element) => element.getClientRects().length > 0;

function focusFirstError() {
    // erst Felder, dann Meldungen zum ganzen Formular
    const candidates = [...document.querySelectorAll('form [aria-invalid="true"]'), ...document.querySelectorAll('form [role="alert"]')];
    for (const invalid of candidates) {
        for (let details = invalid.closest('details:not([open])'); details; details = details.parentElement?.closest('details:not([open])')) {
            details.open = true;
        }
        // formatierter Editor: das Textfeld selbst ist ausgeblendet
        if (invalid.richText?.active()) {
            invalid.richText.focus();

            return;
        }
        // Gruppen (Radio, Kästchen) tragen die Markierung am Rahmen: erstes Feld darin
        const control = invalid.matches(CONTROLS) ? invalid : (invalid.querySelector(CONTROLS) ?? invalid);
        if (!visible(control)) {
            continue;
        }
        if (!control.matches(CONTROLS)) {
            control.tabIndex = -1;
        }
        control.focus({ preventScroll: true });
        control.scrollIntoView({ block: 'center' });

        return;
    }
}

let failed = false;
document.addEventListener('turbo:submit-end', (event) => {
    failed = !event.detail.success && event.detail.fetchResponse?.response.status === 422;
});
document.addEventListener('turbo:render', () => {
    if (failed) {
        failed = false;
        requestAnimationFrame(focusFirstError);
    }
});
// Browserprüfung auf einem zugeklappten Feld: ohne Aufklappen bliebe das Absenden wortlos hängen
document.addEventListener('invalid', (event) => {
    for (let details = event.target.closest('details:not([open])'); details; details = details.parentElement?.closest('details:not([open])')) {
        details.open = true;
    }
}, true);
// Formulare ohne Turbo (öffentliche Seite): Fehler kommen mit einer neu geladenen Seite
document.addEventListener('turbo:load', () => requestAnimationFrame(focusFirstError), { once: true });
