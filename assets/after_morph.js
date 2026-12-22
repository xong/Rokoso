/*
 * Turbo gleicht die Seite nach dem Absenden per Morphing ab (gleiche Adresse, auch bei Formularfehlern): Controller
 * bleiben verbunden, aber im Browser gesetzte Attribute (hidden, disabled) und ergänzte Elemente sind danach weg.
 * Wer in connect() etwas am DOM ändert, stellt es hiermit wieder her. Rückgabe: Funktion zum Abmelden (disconnect).
 */
export function afterMorph(callback) {
    document.addEventListener('turbo:morph', callback);

    return () => document.removeEventListener('turbo:morph', callback);
}
