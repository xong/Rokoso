import { Controller } from '@hotwired/stimulus';

/*
 * Hinweis „Als App installieren“ (z. B. im Forum für Eltern): Knopf, sobald der Browser die Installation anbietet
 * (beforeinstallprompt, gemerkt in pwa.js), auf iPhone/iPad eine Anleitung („Teilen → Zum Home-Bildschirm“).
 * Bleibt verborgen, wenn Rokoso schon als App läuft oder der Browser nichts davon kann.
 */
export default class extends Controller {
    static targets = ['button', 'ios'];

    connect() {
        this.show = this.show.bind(this);
        if (this.installed()) {
            return;
        }
        if (window.rokosoInstallPrompt) {
            this.show();
        } else if (/iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)) {
            this.element.hidden = false;
            this.iosTargets.forEach((el) => { el.hidden = false; });
        }
        window.addEventListener('rokoso:installable', this.show);
    }

    disconnect() {
        window.removeEventListener('rokoso:installable', this.show);
    }

    show() {
        this.element.hidden = false;
        this.buttonTargets.forEach((el) => { el.hidden = false; });
    }

    async install() {
        const prompt = window.rokosoInstallPrompt;
        if (!prompt) {
            return;
        }
        window.rokosoInstallPrompt = null;
        prompt.prompt();
        await prompt.userChoice.catch(() => null);
        this.element.hidden = true;
    }

    installed() {
        return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    }
}
