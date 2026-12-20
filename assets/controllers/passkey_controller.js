import { Controller } from '@hotwired/stimulus';

/*
 * Passkeys (WebAuthn): holt die Optionen vom Server, ruft navigator.credentials.create() (mode „create“) bzw. get()
 * auf und schickt die Antwort im versteckten Feld „credential“ mit dem Formular ab. Ohne WebAuthn im Browser bleibt
 * das Formular versteckt. remember = Selektor einer Checkbox „Angemeldet bleiben“ in einem anderen Formular.
 */
export default class extends Controller {
    static targets = ['credential', 'error'];
    static values = { optionsUrl: String, mode: { type: String, default: 'get' }, remember: String };

    connect() {
        if (window.PublicKeyCredential && navigator.credentials) {
            this.element.hidden = false;
        }
    }

    async submit(event) {
        if (this.credentialTarget.value) {
            return; // zweiter Durchlauf: Antwort ist da, normal absenden
        }
        event.preventDefault();
        this.toggleError(false);
        try {
            const response = await fetch(this.optionsUrlValue, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!response.ok) {
                throw new Error(`Options: ${response.status}`);
            }
            const options = await response.json();
            const credential = this.modeValue === 'create'
                ? await navigator.credentials.create({ publicKey: creationOptions(options) })
                : await navigator.credentials.get({ publicKey: requestOptions(options) });
            this.credentialTarget.value = JSON.stringify(serialize(credential));
            this.copyRemember();
            this.element.requestSubmit(event.submitter ?? undefined);
        } catch (error) {
            // abgebrochen, kein passender Passkey oder Zeit abgelaufen
            console.warn('Passkey', error);
            this.credentialTarget.value = '';
            this.toggleError(true);
        }
    }

    copyRemember() {
        if (!this.rememberValue || !document.querySelector(this.rememberValue)?.checked || this.element.querySelector('[name="_remember_me"]')) {
            return;
        }
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = '_remember_me';
        input.value = 'on';
        this.element.append(input);
    }

    toggleError(visible) {
        if (this.hasErrorTarget) {
            this.errorTarget.hidden = !visible;
        }
    }
}

function fromBase64Url(value) {
    const base64 = value.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(value.length / 4) * 4, '=');
    return Uint8Array.from(atob(base64), (c) => c.charCodeAt(0)).buffer;
}

function toBase64Url(buffer) {
    let binary = '';
    for (const byte of new Uint8Array(buffer)) {
        binary += String.fromCharCode(byte);
    }
    return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

const descriptors = (list) => (list ?? []).map((d) => ({ ...d, id: fromBase64Url(d.id) }));

function creationOptions(options) {
    return {
        ...options,
        challenge: fromBase64Url(options.challenge),
        user: { ...options.user, id: fromBase64Url(options.user.id) },
        excludeCredentials: descriptors(options.excludeCredentials),
    };
}

function requestOptions(options) {
    return { ...options, challenge: fromBase64Url(options.challenge), allowCredentials: descriptors(options.allowCredentials) };
}

function serialize(credential) {
    const r = credential.response;
    const json = {
        id: credential.id,
        rawId: toBase64Url(credential.rawId),
        type: credential.type,
        clientExtensionResults: credential.getClientExtensionResults?.() ?? {},
        response: { clientDataJSON: toBase64Url(r.clientDataJSON) },
    };
    if (r.attestationObject) {
        json.response.attestationObject = toBase64Url(r.attestationObject);
        json.response.transports = r.getTransports?.() ?? [];
    } else {
        json.response.authenticatorData = toBase64Url(r.authenticatorData);
        json.response.signature = toBase64Url(r.signature);
        json.response.userHandle = r.userHandle ? toBase64Url(r.userHandle) : null;
    }
    return json;
}
