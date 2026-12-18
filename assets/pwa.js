// Service Worker registrieren (macht Rokoso installierbar und zeigt ohne Netz eine Offline-Seite)
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

// Chrome/Android melden früh, dass Rokoso installiert werden kann: merken, der install-Controller zeigt dann einen Knopf
window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    window.rokosoInstallPrompt = event;
    window.dispatchEvent(new CustomEvent('rokoso:installable'));
});
