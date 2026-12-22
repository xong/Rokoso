/*
 * Aufbau einer E-Mail im Textfeld: eigener Text, Signatur (nach der Zeile "-- "), zitierte oder weitergeleitete Nachricht.
 * Die Kopfzeilen des Zitats kommen aus den Übersetzungen compose.reply_header und compose.forward_header.
 */
const QUOTE = /^(?:Am .+ schrieb .+:\n>|-{5,} \S.* -{5,}\n)/m;
const SIGNATURE = /^-- ?(?:\n|$)/m;

const trimEnds = (text) => text.replace(/^\s*\n/, '').trimEnd();

export function splitMail(value) {
    const text = value.replace(/\r\n/g, '\n');
    const quoteAt = text.search(QUOTE);
    const above = quoteAt < 0 ? text : text.slice(0, quoteAt);
    const quote = quoteAt < 0 ? '' : text.slice(quoteAt).trimEnd();
    const signatureAt = above.search(SIGNATURE);

    return {
        own: trimEnds(signatureAt < 0 ? above : above.slice(0, signatureAt)),
        signature: signatureAt < 0 ? '' : above.slice(signatureAt).replace(SIGNATURE, '').trimEnd(),
        quote,
    };
}

// Wie ComposeAssistant::withSignature(): oben Platz zum Schreiben, die Signatur über dem Zitat
export function joinMail({ own, signature, quote }) {
    return [own, signature === '' ? null : `-- \n${signature}`, quote === '' ? null : quote].filter((part) => part !== null).join('\n\n');
}
