import { Controller } from '@hotwired/stimulus';

/*
 * Klappt unter einem Forumsbeitrag etwas auf, das erst beim ersten Öffnen geladen wird:
 * „3 Antworten“ (community_replies) und „Wem gefällt das?“ (community_likers).
 * Der Knopf nennt den Bereich in aria-controls und die Adresse in data-url.
 */
export default class extends Controller {
    async toggle(event) {
        const button = event.currentTarget;
        const panel = document.getElementById(button.getAttribute('aria-controls'));
        if (!panel) {
            return;
        }
        if (button.getAttribute('aria-expanded') === 'true') {
            this.close(button, panel);

            return;
        }
        if (!panel.dataset.loaded) {
            if (button.getAttribute('aria-busy') === 'true') {
                return;
            }
            button.setAttribute('aria-busy', 'true');
            try {
                const response = await fetch(button.dataset.url, { headers: { Accept: 'text/html' } });
                if (!response.ok) {
                    throw new Error(String(response.status));
                }
                panel.innerHTML = await response.text();
                panel.dataset.loaded = '1';
            } catch {
                return;
            } finally {
                button.setAttribute('aria-busy', 'false');
            }
        }
        // andere offene Bereiche desselben Beitrags bleiben offen – jeder Knopf steuert nur seinen
        panel.hidden = false;
        button.setAttribute('aria-expanded', 'true');
        panel.animate?.([{ opacity: 0, transform: 'translateY(-4px)' }, { opacity: 1, transform: 'none' }], { duration: 160, easing: 'ease-out' });
    }

    close(button, panel) {
        panel.hidden = true;
        button.setAttribute('aria-expanded', 'false');
    }
}
