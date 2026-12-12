import { Controller } from '@hotwired/stimulus';
import * as Turbo from '@hotwired/turbo';
import { generateCsrfHeaders, removeCsrfToken } from './csrf_protection_controller.js';

/*
 * Angedockter Antwort-Editor im Forum (wie Discourse):
 * - „Antworten“, „Zitieren“ und markierter Text öffnen den Editor unten am Bildschirm, die Beiträge bleiben lesbar,
 * - verkleinern (Esc), vergrößern, schließen; der Entwurf bleibt im Browser erhalten (localStorage pro Thema),
 * - Vorschau über community_preview, Senden per fetch (Strg+Enter); danach springt community-topic zur neuen Antwort.
 * Ohne JavaScript ist der Editor ein normales Formular am Ende der Seite (?antwort=N bzw. ?zitat=N).
 */
const OPEN = ['open', 'max'];

export default class extends Controller {
    static targets = [
        'dock', 'title', 'minimize', 'maximize', 'form', 'body', 'replyTo', 'replyInfo', 'replyLabel',
        'write', 'preview', 'previewToggle', 'error', 'submit', 'discard', 'status', 'quoteButton', 'text',
    ];

    static values = {
        replyLabel: String,
        previewUrl: String,
        token: String,
        draftKey: String,
        discardConfirm: String,
        error: String,
        empty: String,
        posted: String,
        draft: String,
    };

    connect() {
        this.selection = null;
        this.onSelection = () => this.checkSelection();
        document.addEventListener('selectionchange', this.onSelection);
        if (!this.hasDockTarget || document.documentElement.hasAttribute('data-turbo-preview')) {
            return;
        }
        // der Editor füllt seine Höhe selbst aus, autogrow würde dagegen arbeiten
        this.bodyTarget.dataset.autogrow = 'false';
        this.bodyTarget.style.height = '';
        this.resize = new ResizeObserver(() => this.measure());
        this.resize.observe(this.dockTarget);

        const draft = this.loadDraft();
        const hasInput = this.bodyTarget.value.trim() !== '';
        if (draft && !hasInput) {
            this.bodyTarget.value = draft.body;
            if (draft.replyTo) {
                this.setReply(draft.replyTo, draft.name ?? '');
            }
        }
        if (this.replyToTarget.value && !this.replyName) {
            this.setReply(this.replyToTarget.value, '');
        }
        this.updateDiscard();
        // Antwort-Link ohne JavaScript (?antwort=N, ?zitat=N) bzw. Formularfehler: offen; gespeicherter Entwurf: klein
        const invalid = this.formTarget.querySelector('[aria-invalid="true"]') !== null;
        const params = new URLSearchParams(window.location.search);
        if (invalid || params.has('antwort') || params.has('zitat')) {
            this.setState('open');
            requestAnimationFrame(() => this.focusBody(true));
        } else {
            this.setState(this.bodyTarget.value.trim() !== '' ? 'min' : 'closed');
        }
    }

    disconnect() {
        document.removeEventListener('selectionchange', this.onSelection);
        this.resize?.disconnect();
        clearTimeout(this.saveTimer);
        if (this.hasDockTarget) {
            this.saveDraft();
        }
        const root = document.documentElement;
        root.style.removeProperty('--composer-height');
        delete root.dataset.composerOpen;
    }

    /* ---------- Zustand ---------- */

    get state() {
        return this.hasDockTarget ? this.dockTarget.dataset.state : 'static';
    }

    setState(state) {
        const dock = this.dockTarget;
        dock.dataset.state = state;
        const root = document.documentElement;
        if (OPEN.includes(state)) {
            root.dataset.composerOpen = '';
        } else {
            delete root.dataset.composerOpen;
        }
        const minimized = state === 'min';
        const button = this.minimizeTarget;
        const label = minimized ? button.dataset.labelRestore : button.dataset.labelMin;
        button.setAttribute('aria-label', label);
        button.title = label;
        button.setAttribute('aria-expanded', minimized ? 'false' : 'true');
        this.maximizeTarget.setAttribute('aria-pressed', state === 'max' ? 'true' : 'false');
        this.updateTitle();
        this.measure();
    }

    measure() {
        const root = document.documentElement;
        if (!this.hasDockTarget || ['closed', 'static'].includes(this.state)) {
            root.style.removeProperty('--composer-height');

            return;
        }
        root.style.setProperty('--composer-height', `${this.dockTarget.offsetHeight}px`);
    }

    open() {
        if (this.state !== 'max') {
            this.setState('open');
        }
        this.focusBody(true);
    }

    toggleMinimize() {
        if (this.state === 'min') {
            this.open();
        } else {
            this.minimize();
        }
    }

    minimize() {
        this.setState('min');
        this.showWrite();
        this.minimizeTarget.focus();
    }

    toggleMaximize() {
        this.setState(this.state === 'max' ? 'open' : 'max');
        this.focusBody();
    }

    close() {
        this.saveDraft();
        if (this.bodyTarget.value.trim() !== '') {
            this.minimize();

            return;
        }
        this.setState('closed');
        this.showWrite();
        this.returnFocus();
    }

    discard() {
        if (this.bodyTarget.value.trim() !== '' && !window.confirm(this.discardConfirmValue)) {
            return;
        }
        this.reset();
        this.setState('closed');
        this.returnFocus();
    }

    reset() {
        this.bodyTarget.value = '';
        this.bodyTarget.dispatchEvent(new Event('input', { bubbles: true }));
        this.clearReply(false);
        this.removeDraft();
        this.showWrite();
        this.showError(null);
        this.updateDiscard();
    }

    /* Klick auf die Titelleiste des verkleinerten Editors öffnet ihn wieder */
    barClick(event) {
        if (this.state === 'min' && !event.target.closest('button, a')) {
            this.open();
        }
    }

    key(event) {
        if (event.key === 'Escape' && OPEN.includes(this.state) && !event.defaultPrevented) {
            event.preventDefault();
            this.minimize();
        } else if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
            event.preventDefault();
            this.formTarget.requestSubmit();
        }
    }

    returnFocus() {
        const opener = this.opener;
        this.opener = null;
        if (opener?.isConnected) {
            opener.focus({ preventScroll: true });
        }
    }

    /* ---------- Antworten und Zitieren ---------- */

    replyTopic(event) {
        if (!this.hasDockTarget) {
            return;
        }
        event.preventDefault();
        this.remember(event);
        this.clearReply(false);
        this.open();
    }

    reply(event) {
        if (!this.hasDockTarget) {
            return;
        }
        event.preventDefault();
        this.remember(event);
        const { number, name } = event.params;
        this.setReply(number, name);
        this.open();
    }

    quote(event) {
        if (!this.hasDockTarget) {
            return;
        }
        event.preventDefault();
        this.remember(event);
        const { number, name, full } = event.params;
        this.setReply(number, name);
        this.insert(full);
    }

    remember(event) {
        // Menüeinträge verschwinden mit dem Menü – dann zum Beitrag zurück
        const trigger = event.currentTarget;
        this.opener = trigger.closest('details')?.querySelector('summary') ?? trigger;
    }

    /* Mausklick auf „Zitieren“ soll die Textauswahl nicht aufheben */
    keep(event) {
        event.preventDefault();
    }

    quoteSelection() {
        if (!this.selection || !this.hasDockTarget) {
            return;
        }
        const { number, name, header, text } = this.selection;
        const lines = text.trim().split('\n').map((line) => `> ${line}`);
        this.opener = document.getElementById(`post-${number}`);
        this.setReply(number, name);
        this.insert(`${header}\n${lines.join('\n')}`);
        this.hideQuoteButton();
        window.getSelection()?.removeAllRanges();
    }

    clearReply(focus = true) {
        this.replyToTarget.value = '';
        this.replyName = '';
        this.replyInfoTarget.hidden = true;
        this.updateTitle();
        if (focus === true || focus?.type === 'click') {
            this.scheduleSave();
            this.focusBody();
        }
    }

    setReply(number, name) {
        this.replyToTarget.value = String(number);
        this.replyName = name || '';
        const label = this.replyLabelValue || '#%number%';
        this.replyLabelTarget.textContent = label.replace('%number%', String(number)).replace('%name%', name || `#${number}`);
        this.replyInfoTarget.hidden = false;
        this.updateTitle();
        this.scheduleSave();
    }

    /* Titel = Thema; der Bezug steht darunter (mit „Bezug entfernen“), im verkleinerten Editor im Titel */
    updateTitle() {
        const title = this.titleTarget;
        const minimized = this.state === 'min' && this.replyToTarget.value;
        title.textContent = minimized ? this.replyLabelTarget.textContent : title.dataset.default;
    }

    insert(markdown) {
        const input = this.bodyTarget;
        const before = input.value.trimEnd();
        input.value = `${before}${before ? '\n\n' : ''}${markdown}\n\n`;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        this.open();
    }

    focusBody(toEnd = false) {
        this.showWrite();
        const input = this.bodyTarget;
        input.focus({ preventScroll: true });
        if (toEnd) {
            input.setSelectionRange(input.value.length, input.value.length);
            input.scrollTop = input.scrollHeight;
        }
    }

    /* ---------- Entwurf ---------- */

    changed(event) {
        if (event.target === this.bodyTarget) {
            this.showError(null);
            this.updateDiscard();
            this.scheduleSave();
        }
    }

    updateDiscard() {
        this.discardTarget.hidden = this.bodyTarget.value.trim() === '';
    }

    scheduleSave() {
        clearTimeout(this.saveTimer);
        this.saveTimer = setTimeout(() => this.saveDraft(), 500);
    }

    saveDraft() {
        clearTimeout(this.saveTimer);
        const body = this.bodyTarget.value;
        if (body.trim() === '') {
            this.removeDraft();

            return;
        }
        try {
            window.localStorage.setItem(this.draftKeyValue, JSON.stringify({ body, replyTo: this.replyToTarget.value, name: this.replyName ?? '' }));
        } catch {
            // ohne Speicher (privater Modus) bleibt der Entwurf nur bis zum Neuladen
        }
    }

    loadDraft() {
        try {
            const draft = JSON.parse(window.localStorage.getItem(this.draftKeyValue) ?? 'null');

            return draft && typeof draft.body === 'string' && draft.body.trim() !== '' ? draft : null;
        } catch {
            return null;
        }
    }

    removeDraft() {
        clearTimeout(this.saveTimer);
        try {
            window.localStorage.removeItem(this.draftKeyValue);
        } catch {
            // nichts zu tun
        }
    }

    /* ---------- Vorschau ---------- */

    async togglePreview() {
        if (!this.previewTarget.hidden) {
            this.showWrite();
            this.bodyTarget.focus();

            return;
        }
        const preview = this.previewTarget;
        const text = this.bodyTarget.value;
        if (text.trim() === '') {
            preview.textContent = this.emptyValue;
        } else {
            const body = new FormData();
            body.set('_token', this.tokenValue);
            body.set('body', text);
            try {
                const response = await fetch(this.previewUrlValue, { method: 'POST', body, headers: { Accept: 'text/html' } });
                if (!response.ok) {
                    throw new Error(String(response.status));
                }
                preview.innerHTML = await response.text();
            } catch {
                this.showError(this.errorValue);

                return;
            }
        }
        this.writeTarget.hidden = true;
        preview.hidden = false;
        this.previewToggleTarget.setAttribute('aria-pressed', 'true');
    }

    showWrite() {
        if (!this.hasWriteTarget) {
            return;
        }
        this.writeTarget.hidden = false;
        this.previewTarget.hidden = true;
        this.previewToggleTarget.setAttribute('aria-pressed', 'false');
    }

    /* ---------- Senden ---------- */

    async submit(event) {
        if (!this.hasDockTarget || event.defaultPrevented) {
            return;
        }
        event.preventDefault();
        if (this.sending) {
            return;
        }
        const form = this.formTarget;
        this.showWrite();
        if (!form.checkValidity()) {
            this.open();
            form.reportValidity();

            return;
        }
        this.sending = true;
        this.submitTarget.disabled = true;
        this.formTarget.setAttribute('aria-busy', 'true');
        let response;
        try {
            response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form, event.submitter),
                headers: { Accept: 'application/json', ...generateCsrfHeaders(form) },
            });
        } catch {
            response = null;
        } finally {
            removeCsrfToken(form);
            this.sending = false;
            this.submitTarget.disabled = false;
            this.formTarget.setAttribute('aria-busy', 'false');
        }
        if (response?.redirected) {
            // z. B. Profil fehlt noch: Entwurf bleibt, Seite wechselt
            this.saveDraft();
            Turbo.visit(response.url);

            return;
        }
        if (response?.ok) {
            const data = await response.json();
            this.reset();
            this.setState('closed');
            this.opener = null;
            this.dispatch('posted', { detail: { number: data.number, date: data.date, message: data.message ?? this.postedValue } });

            return;
        }
        let message = this.errorValue;
        if (response?.status === 422) {
            try {
                const data = await response.json();
                if (Array.isArray(data.errors) && data.errors.length > 0) {
                    message = data.errors.join(' ');
                }
            } catch {
                // allgemeine Meldung
            }
        }
        this.showError(message);
        this.open();
    }

    showError(message) {
        if (!this.hasErrorTarget) {
            return;
        }
        this.errorTarget.textContent = message ?? '';
        this.errorTarget.hidden = !message;
        this.bodyTarget.toggleAttribute('aria-invalid', Boolean(message));
    }

    /* ---------- Textauswahl zitieren ---------- */

    checkSelection() {
        if (!this.hasQuoteButtonTarget || !this.hasDockTarget) {
            return;
        }
        const selection = window.getSelection();
        if (!selection || selection.isCollapsed || selection.rangeCount === 0) {
            // Fokus auf dem Knopf (Tastatur) hebt die Auswahl auf – Knopf dann nicht verstecken
            if (document.activeElement !== this.quoteButtonTarget) {
                this.hideQuoteButton();
            }

            return;
        }
        const range = selection.getRangeAt(0);
        const text = this.textTargets.find((element) => element.contains(range.commonAncestorContainer));
        const content = selection.toString();
        if (!text || content.trim() === '') {
            this.hideQuoteButton();

            return;
        }
        this.selection = { number: text.dataset.number, name: text.dataset.name ?? '', header: text.dataset.header, text: content };
        const rect = range.getBoundingClientRect();
        const button = this.quoteButtonTarget;
        button.hidden = false;
        const top = rect.top > 48 ? rect.top - button.offsetHeight - 8 : rect.bottom + 8;
        const left = Math.min(Math.max(8, rect.left), window.innerWidth - button.offsetWidth - 8);
        button.style.top = `${top}px`;
        button.style.left = `${left}px`;
    }

    hideQuoteButton() {
        if (this.hasQuoteButtonTarget) {
            this.quoteButtonTarget.hidden = true;
        }
        this.selection = null;
    }
}
