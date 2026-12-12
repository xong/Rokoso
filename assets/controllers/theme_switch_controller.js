import { Controller } from '@hotwired/stimulus';
import { applyTheme } from '../theme.js';

/*
 * Farbschema-Umschalter (Hell, wie Betriebssystem, Dunkel): wirkt sofort ohne Neuladen.
 * Öffentliche Seiten merken die Wahl im Cookie public_theme, in der App speichert das Formular sie im Profil (per fetch).
 * Ohne JavaScript schickt das Formular die Wahl ab und kommt auf dieselbe Seite zurück.
 */
const COOKIE = 'public_theme';

export default class extends Controller {
    static values = { scope: String };

    connect() {
        this.onChange = (event) => this.mark(event.detail.theme);
        document.addEventListener('theme:changed', this.onChange);
        this.mark(document.documentElement.dataset.theme);
    }

    disconnect() {
        document.removeEventListener('theme:changed', this.onChange);
    }

    choose(event) {
        event.preventDefault();
        const theme = event.currentTarget.value;
        applyTheme(theme);
        if (this.scopeValue === 'public') {
            const secure = window.location.protocol === 'https:' ? '; Secure' : '';
            document.cookie = `${COOKIE}=${theme}; path=/p; max-age=31536000; SameSite=Lax${secure}`;
        } else {
            const body = new FormData(this.element);
            body.set('theme', theme);
            fetch(this.element.action, { method: 'POST', body, headers: { Accept: 'application/json' } }).catch(() => {});
        }
        document.dispatchEvent(new CustomEvent('theme:changed', { detail: { theme } }));
    }

    mark(theme) {
        for (const button of this.element.querySelectorAll('button[name="theme"]')) {
            button.setAttribute('aria-pressed', button.value === theme ? 'true' : 'false');
        }
    }
}
