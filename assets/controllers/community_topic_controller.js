import { Controller } from '@hotwired/stimulus';
import * as Turbo from '@hotwired/turbo';

/*
 * Themenansicht im Forum wie bei Discourse:
 * - Beiträge laden beim Scrollen nach oben und unten nach (Fragmente von community_posts),
 * - die Zeitleiste (Desktop) bzw. die Fortschrittsanzeige (mobil) zeigt die Position und springt per Klick, Ziehen oder Tasten,
 * - die Adresse folgt dem gelesenen Beitrag (/t/{id}/{nummer}), gelesene Beiträge meldet community_read,
 * - Aktionen an Beiträgen (Gefällt mir, Lesezeichen, Löschen …) ersetzen nur den Beitrag,
 * - neue Antworten anderer erscheinen beim Lesen als „n neue Antworten“ (community_state, alle 30 Sekunden bei sichtbarem Tab),
 * - im Editor bearbeitete Beiträge ersetzen nur sich selbst (community-composer:edited),
 * - Tastenkürzel: j/k Beitrag vor/zurück, r antworten, Umschalt+r auf den Beitrag antworten, l Gefällt mir, b Lesezeichen.
 * Ohne JavaScript bleiben Seitenzahlen und normale Formulare.
 */
let lastVisit = null;
document.addEventListener('turbo:visit', (event) => {
    lastVisit = event.detail.action;
});

const LOAD_MARGIN = 800;
const POLL_INTERVAL = 30000;

export default class extends Controller {
    static targets = ['list', 'post', 'before', 'after', 'status', 'track', 'handle', 'fill', 'label', 'date', 'panel', 'range', 'pill', 'bar', 'pillLabel', 'heading', 'newPill', 'newLabel'];
    static values = {
        fragmentUrl: String,
        readUrl: String,
        topicUrl: String,
        token: String,
        target: Number,
        lastRead: Number,
        stream: Array,
        dates: Array,
        position: String,
        valuetext: String,
        stateUrl: String,
        newOne: String,
        newMany: String,
    };

    connect() {
        if (document.documentElement.hasAttribute('data-turbo-preview')) {
            return;
        }
        document.documentElement.dataset.communityStream = '';
        this.loading = { before: false, after: false };
        this.current = 0;
        this.read = this.lastReadValue;
        this.fresh = [];
        this.polledAt = Date.now();
        this.sentRead = this.lastReadValue;
        this.dateFormat = new Intl.DateTimeFormat(document.documentElement.lang || 'de', { day: 'numeric', month: 'short', year: 'numeric' });

        this.observer = new IntersectionObserver((entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    entry.target === this.afterTarget ? this.loadAfter() : this.loadBefore();
                }
            }
        }, { rootMargin: `${LOAD_MARGIN}px 0px` });

        this.onScroll = () => {
            if (!this.frame) {
                this.frame = requestAnimationFrame(() => {
                    this.frame = null;
                    this.update();
                });
            }
        };
        this.onSubmit = (event) => this.submitAction(event);
        this.onLeave = () => this.sendRead();
        this.onMorph = () => this.afterMorph();
        this.onOutside = (event) => {
            if (this.hasPanelTarget && !this.panelTarget.hidden && !event.target.closest('.community-progress')) {
                this.togglePanel(false);
            }
        };
        window.addEventListener('scroll', this.onScroll, { passive: true });
        window.addEventListener('resize', this.onScroll, { passive: true });
        window.addEventListener('pagehide', this.onLeave);
        document.addEventListener('turbo:morph', this.onMorph);
        document.addEventListener('click', this.onOutside);
        this.listTarget.addEventListener('submit', this.onSubmit);

        // Zurück-Navigation stellt Inhalt und Scrollposition selbst wieder her
        const restore = lastVisit === 'restore';
        lastVisit = null;
        requestAnimationFrame(() => {
            if (!restore) {
                this.land();
            }
            this.observeSentinels();
            this.update();
        });
        this.schedulePoll();
    }

    disconnect() {
        if (!this.observer) {
            return;
        }
        this.sendRead();
        delete document.documentElement.dataset.communityStream;
        this.observer.disconnect();
        this.observer = null;
        cancelAnimationFrame(this.frame);
        this.frame = null;
        clearTimeout(this.readTimer);
        clearTimeout(this.keyTimer);
        clearTimeout(this.pollTimer);
        this.pollTimer = null;
        window.removeEventListener('scroll', this.onScroll);
        window.removeEventListener('resize', this.onScroll);
        window.removeEventListener('pagehide', this.onLeave);
        document.removeEventListener('turbo:morph', this.onMorph);
        document.removeEventListener('click', this.onOutside);
        this.listTarget.removeEventListener('submit', this.onSubmit);
    }

    /* ---------- Laden ---------- */

    observeSentinels() {
        this.observer.disconnect();
        if (this.hasBeforeTarget) {
            this.observer.observe(this.beforeTarget);
        }
        if (this.hasAfterTarget) {
            this.observer.observe(this.afterTarget);
        }
    }

    async loadAfter() {
        if (this.loading.after || !this.hasAfterTarget || this.afterTarget.hidden) {
            return;
        }
        const last = this.lastNumber();
        if (last >= this.maxNumber()) {
            this.afterTarget.hidden = true;
            return;
        }
        this.loading.after = true;
        const posts = await this.fetchPosts({ after: last });
        this.loading.after = false;
        if (posts === null) {
            return;
        }
        const fresh = posts.filter((post) => !this.postElement(Number(post.dataset.number)));
        this.listTarget.append(...fresh);
        if (fresh.length === 0 || this.lastNumber() >= this.maxNumber()) {
            this.afterTarget.hidden = true;
        }
        this.update();
        this.recheck(this.afterTarget, () => this.loadAfter());
    }

    async loadBefore() {
        if (this.loading.before || !this.hasBeforeTarget || this.beforeTarget.hidden) {
            return;
        }
        const first = this.firstNumber();
        if (first <= this.minNumber()) {
            this.beforeTarget.hidden = true;
            return;
        }
        this.loading.before = true;
        const posts = await this.fetchPosts({ before: first });
        this.loading.before = false;
        if (posts === null) {
            return;
        }
        const fresh = posts.filter((post) => !this.postElement(Number(post.dataset.number)));
        // Beiträge oben einfügen, ohne dass sich der gelesene Text verschiebt
        const anchor = this.postTargets.find((post) => post.getBoundingClientRect().bottom > 0);
        const top = anchor?.getBoundingClientRect().top;
        this.listTarget.prepend(...fresh);
        if (fresh.length === 0 || this.firstNumber() <= this.minNumber()) {
            this.beforeTarget.hidden = true;
        }
        if (anchor) {
            window.scrollBy({ top: anchor.getBoundingClientRect().top - top, behavior: 'instant' });
        }
        this.update();
        this.recheck(this.beforeTarget, () => this.loadBefore());
    }

    /* Der Beobachter meldet nur Wechsel: liegt der Platzhalter nach dem Laden noch im Bereich, gleich weiterladen */
    recheck(sentinel, load) {
        if (sentinel.hidden) {
            return;
        }
        const rect = sentinel.getBoundingClientRect();
        if (rect.bottom > -LOAD_MARGIN && rect.top < window.innerHeight + LOAD_MARGIN) {
            load();
        }
    }

    async fetchPosts(params) {
        const url = new URL(this.fragmentUrlValue, window.location.href);
        for (const [name, value] of Object.entries(params)) {
            url.searchParams.set(name, String(value));
        }
        this.listTarget.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, { headers: { Accept: 'text/html' } });

            return response.ok ? this.parse(await response.text()) : null;
        } catch {
            return null;
        } finally {
            this.listTarget.setAttribute('aria-busy', 'false');
        }
    }

    parse(html) {
        const template = document.createElement('template');
        template.innerHTML = html;

        return [...template.content.children].filter((element) => element.matches('li[data-number]'));
    }

    /* ---------- Springen ---------- */

    land() {
        const target = this.targetValue;
        if (target <= 0) {
            return;
        }
        const element = this.postElement(target, true);
        if (element) {
            element.scrollIntoView({ block: 'start', behavior: 'instant' });
            if (target > 1) {
                this.highlight(element);
            }
        }
    }

    async jumpTo(number, { highlight = false, focus = false } = {}) {
        let element = this.postElement(number);
        if (!element) {
            const posts = await this.fetchPosts({ near: number });
            if (posts === null || posts.length === 0) {
                Turbo.visit(`${this.topicUrlValue}/${number}`);

                return;
            }
            this.listTarget.replaceChildren(...posts);
            this.beforeTarget.hidden = this.firstNumber() <= this.minNumber();
            this.afterTarget.hidden = this.lastNumber() >= this.maxNumber();
            element = this.postElement(number, true);
        }
        if (!element) {
            return;
        }
        element.scrollIntoView({ block: 'start', behavior: 'instant' });
        if (highlight) {
            this.highlight(element);
        }
        if (focus) {
            this.focusPost(element);
        }
        this.update();
    }

    jumpFirst() {
        this.togglePanel(false);
        this.jumpTo(this.minNumber(), { focus: true });
    }

    jumpLast() {
        this.togglePanel(false);
        this.jumpTo(this.maxNumber(), { highlight: true, focus: true });
    }

    highlight(element) {
        element.removeAttribute('data-highlight');
        void element.offsetWidth;
        element.setAttribute('data-highlight', '');
        setTimeout(() => element.removeAttribute('data-highlight'), 2500);
    }

    focusPost(element) {
        element.setAttribute('tabindex', '-1');
        element.focus({ preventScroll: true });
    }

    /* Neue eigene Antwort aus dem Editor: an den Strom anhängen bzw. hinspringen und hervorheben */
    async posted(event) {
        const { number, date, message } = event.detail;
        if (!this.streamValue.includes(number)) {
            this.streamValue = [...this.streamValue, number];
            this.datesValue = [...this.datesValue, date];
        }
        if (this.afterTarget.hidden && !this.postElement(number)) {
            const posts = await this.fetchPosts({ after: this.lastNumber() });
            if (posts) {
                this.listTarget.append(...posts.filter((post) => !this.postElement(Number(post.dataset.number))));
            }
        }
        const element = this.postElement(number);
        if (element) {
            element.scrollIntoView({ block: 'center', behavior: 'instant' });
            this.highlight(element);
            this.focusPost(element);
            this.update();
        } else {
            await this.jumpTo(number, { highlight: true, focus: true });
        }
        if (message) {
            this.announce(message);
        }
    }

    /* Links auf Beiträge desselben Themas (Bezug, aufgeklappte Antworten) springen ohne Neuladen */
    jump(event) {
        const number = Number(event.params.number);
        if (!number || !this.observer) {
            return;
        }
        event.preventDefault();
        this.jumpTo(number, { highlight: true, focus: true });
    }

    /* Im Editor bearbeiteter Beitrag: nur ihn ersetzen, beim ersten Beitrag auch den Titel */
    edited(event) {
        const { number, html, title, message } = event.detail;
        const post = this.postElement(number);
        const [replacement] = this.parse(html ?? '');
        if (post && replacement) {
            post.replaceWith(replacement);
            this.highlight(replacement);
            this.focusPost(replacement);
        }
        this.setTitle(title);
        if (message) {
            this.announce(message);
        }
    }

    setTitle(title) {
        if (!title || !this.hasHeadingTarget) {
            return;
        }
        const old = this.headingTarget.textContent;
        if (old !== title) {
            this.headingTarget.textContent = title;
            document.title = document.title.replace(old, title);
        }
    }

    /* ---------- Neue Antworten (live) ---------- */

    schedulePoll() {
        clearTimeout(this.pollTimer);
        if (this.stateUrlValue && this.observer) {
            this.pollTimer = setTimeout(() => this.poll(), POLL_INTERVAL);
        }
    }

    visibility() {
        if (document.visibilityState === 'visible' && this.observer && Date.now() - this.polledAt > POLL_INTERVAL / 2) {
            this.poll();
        }
    }

    async poll() {
        clearTimeout(this.pollTimer);
        if (document.visibilityState !== 'visible') {
            // im Hintergrund nicht fragen; visibility() holt es beim Zurückkehren nach
            this.polledAt = 0;

            return;
        }
        this.polledAt = Date.now();
        try {
            const response = await fetch(this.stateUrlValue, { headers: { Accept: 'application/json' } });
            if (response.ok) {
                this.applyState(await response.json());
            }
        } catch {
            // beim nächsten Mal wieder
        }
        this.schedulePoll();
    }

    applyState({ stream, title }) {
        if (!this.observer || !Array.isArray(stream) || stream.length === 0) {
            return;
        }
        const known = new Set(this.streamValue);
        const added = stream.map((entry) => entry[0]).filter((number) => !known.has(number) && number > this.maxNumber());
        this.streamValue = stream.map((entry) => entry[0]);
        this.datesValue = stream.map((entry) => entry[1]);
        this.setTitle(title);
        if (added.length === 0) {
            this.render(this.indexOf(this.current));

            return;
        }
        this.fresh = [...new Set([...this.fresh, ...added])];
        // Ende geladen: der Platzhalter lädt die neuen Beiträge, sobald er ins Bild kommt
        if (this.hasAfterTarget && this.afterTarget.hidden && this.lastNumber() < this.maxNumber()) {
            this.afterTarget.hidden = false;
            this.observeSentinels();
        }
        this.update();
        this.renderFresh(true);
    }

    renderFresh(announce = false) {
        if (!this.hasNewPillTarget) {
            return;
        }
        this.fresh = this.fresh.filter((number) => number > this.read);
        const count = this.fresh.length;
        this.newPillTarget.hidden = count === 0;
        if (count === 0) {
            return;
        }
        const label = (count === 1 ? this.newOneValue : this.newManyValue).replace('%count%', String(count));
        this.newLabelTarget.textContent = label;
        if (announce) {
            this.announce(label);
        }
    }

    showNew() {
        const first = Math.min(...this.fresh);
        this.newPillTarget.hidden = true;
        if (Number.isFinite(first)) {
            this.jumpTo(first, { highlight: true, focus: true });
        }
    }

    /* ---------- Position, Adresse, gelesen ---------- */

    update() {
        const posts = this.postTargets;
        if (posts.length === 0) {
            return;
        }
        const line = Math.min(window.innerHeight * 0.3, 220);
        let index = this.lastIndexWhere(posts, (post) => post.getBoundingClientRect().top <= line);
        const atEnd = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4;
        if (atEnd && this.afterTarget.hidden) {
            index = posts.length - 1;
        }
        const current = Number(posts[Math.max(0, index)].dataset.number);

        // gelesen = mindestens ein Stück des Beitrags war im Bild
        const seen = this.lastIndexWhere(posts, (post) => post.getBoundingClientRect().top < window.innerHeight - 40);
        if (seen >= 0) {
            const number = Number(posts[seen].dataset.number);
            if (number > this.read) {
                this.read = number;
                clearTimeout(this.readTimer);
                this.readTimer = setTimeout(() => this.sendRead(), 1500);
            }
        }

        if (current !== this.current) {
            this.current = current;
            this.replaceUrl(current);
        }
        if (!this.dragging && !this.keyTimer && !this.rangeActive) {
            this.render(this.indexOf(current));
        }
        if (this.fresh.length > 0) {
            this.renderFresh();
        }
    }

    /* Index des letzten Elements, für das die (von vorne nach hinten einmal wechselnde) Bedingung gilt; -1 = keins */
    lastIndexWhere(list, test) {
        let low = 0;
        let high = list.length - 1;
        let found = -1;
        while (low <= high) {
            const middle = (low + high) >> 1;
            if (test(list[middle])) {
                found = middle;
                low = middle + 1;
            } else {
                high = middle - 1;
            }
        }

        return found;
    }

    replaceUrl(number) {
        const path = number <= this.minNumber() ? this.topicUrlValue : `${this.topicUrlValue}/${number}`;
        if (window.location.pathname === path && window.location.search === '' && window.location.hash === '') {
            return;
        }
        const url = new URL(path, window.location.href);
        // über Turbo, damit „Zurück“ den Zwischenspeicher unter der neuen Adresse findet
        const history = Turbo.session?.history;
        if (history?.replace) {
            history.replace(url, history.restorationIdentifier);
        } else {
            window.history.replaceState(window.history.state, '', url);
        }
    }

    sendRead() {
        clearTimeout(this.readTimer);
        if (!this.readUrlValue || this.read <= this.sentRead) {
            return;
        }
        const body = new FormData();
        body.set('_token', this.tokenValue);
        body.set('number', String(this.read));
        const sent = this.read;
        this.sentRead = sent;
        fetch(this.readUrlValue, { method: 'POST', body, keepalive: true }).catch(() => {
            this.sentRead = Math.min(this.sentRead, sent - 1);
        });
    }

    render(index) {
        const total = this.streamValue.length;
        if (total === 0 || index < 0) {
            return;
        }
        const label = this.positionValue.replace('%current%', index + 1).replace('%total%', total);
        const date = this.dateFormat.format(new Date(this.datesValue[index] * 1000));
        const valuetext = `${this.valuetextValue.replace('%current%', index + 1).replace('%total%', total)}, ${date}`;
        if (this.hasTrackTarget) {
            this.trackTarget.style.setProperty('--position', total > 1 ? index / (total - 1) : 0);
            this.trackTarget.setAttribute('aria-valuenow', String(index + 1));
            this.trackTarget.setAttribute('aria-valuemax', String(total));
            this.trackTarget.setAttribute('aria-valuetext', valuetext);
            this.labelTarget.textContent = label;
            this.dateTarget.textContent = date;
        }
        if (this.hasPillTarget) {
            this.pillLabelTarget.textContent = label;
            this.pillTarget.setAttribute('aria-label', valuetext);
            this.barTarget.style.width = `${((index + 1) / total) * 100}%`;
        }
        if (this.hasRangeTarget && !this.rangeActive) {
            this.rangeTarget.max = String(total);
            this.rangeTarget.value = String(index + 1);
            this.rangeTarget.setAttribute('aria-valuetext', valuetext);
        }
    }

    /* ---------- Zeitleiste ---------- */

    dragStart(event) {
        if (event.button !== 0) {
            return;
        }
        event.preventDefault();
        const track = this.trackTarget;
        track.focus({ preventScroll: true });
        track.setPointerCapture(event.pointerId);
        track.dataset.dragging = '';
        this.dragging = true;
        const move = (e) => {
            this.dragIndex = this.indexAt(e.clientY);
            this.render(this.dragIndex);
        };
        const end = () => {
            track.removeEventListener('pointermove', move);
            track.removeEventListener('pointerup', end);
            track.removeEventListener('pointercancel', end);
            delete track.dataset.dragging;
            this.dragging = false;
            this.jumpTo(this.streamValue[this.dragIndex], { highlight: true });
        };
        move(event);
        track.addEventListener('pointermove', move);
        track.addEventListener('pointerup', end);
        track.addEventListener('pointercancel', end);
    }

    indexAt(clientY) {
        const rect = this.trackTarget.getBoundingClientRect();
        const handle = this.handleTarget.offsetHeight || 40;
        const ratio = Math.min(1, Math.max(0, (clientY - rect.top - handle / 2) / Math.max(1, rect.height - handle)));

        return Math.round(ratio * (this.streamValue.length - 1));
    }

    trackKey(event) {
        const last = this.streamValue.length - 1;
        let index = this.keyIndex ?? this.indexOf(this.current);
        switch (event.key) {
            case 'ArrowDown':
            case 'ArrowRight':
                index += 1;
                break;
            case 'ArrowUp':
            case 'ArrowLeft':
                index -= 1;
                break;
            case 'PageDown':
                index += 10;
                break;
            case 'PageUp':
                index -= 10;
                break;
            case 'Home':
                index = 0;
                break;
            case 'End':
                index = last;
                break;
            default:
                return;
        }
        event.preventDefault();
        this.keyIndex = Math.min(last, Math.max(0, index));
        this.render(this.keyIndex);
        // erst springen, wenn die Taste eine Weile ruht
        clearTimeout(this.keyTimer);
        this.keyTimer = setTimeout(() => {
            const number = this.streamValue[this.keyIndex];
            this.keyTimer = null;
            this.keyIndex = null;
            this.jumpTo(number, { highlight: true });
        }, 350);
    }

    togglePanel(open) {
        if (!this.hasPanelTarget) {
            return;
        }
        const show = typeof open === 'boolean' ? open : this.panelTarget.hidden;
        this.panelTarget.hidden = !show;
        this.pillTarget.setAttribute('aria-expanded', show ? 'true' : 'false');
    }

    rangeInput() {
        this.rangeActive = true;
        this.render(Number(this.rangeTarget.value) - 1);
    }

    rangeChange() {
        this.rangeActive = false;
        this.jumpTo(this.streamValue[Number(this.rangeTarget.value) - 1], { highlight: true });
    }

    /* ---------- Aktionen an Beiträgen ---------- */

    async submitAction(event) {
        const form = event.target;
        const post = form.closest('li[data-number]');
        if (event.defaultPrevented || !post || form.hasAttribute('data-community-topic-reload')) {
            return;
        }
        event.preventDefault();
        const question = form.dataset.turboConfirm;
        if (question && !window.confirm(question)) {
            return;
        }
        const shortcut = event.submitter?.dataset.shortcut;
        const hadFocus = post.contains(document.activeElement);
        let response;
        try {
            response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form, event.submitter),
                headers: { 'X-Community-Fragment': '1', Accept: 'text/html' },
            });
        } catch {
            form.submit();

            return;
        }
        if (response.redirected) {
            Turbo.visit(response.url);

            return;
        }
        if (!response.ok) {
            Turbo.visit(window.location.href, { action: 'replace' });

            return;
        }
        const [replacement] = this.parse(await response.text());
        if (!replacement) {
            post.remove();
            this.update();

            return;
        }
        if (post.hasAttribute('data-selected')) {
            replacement.setAttribute('data-selected', '');
        }
        post.replaceWith(replacement);
        if (hadFocus) {
            const button = shortcut ? replacement.querySelector(`[data-shortcut="${shortcut}"]`) : null;
            button ? button.focus() : this.focusPost(replacement);
        }
    }

    afterMorph() {
        this.observeSentinels();
        this.current = 0;
        this.update();
    }

    /* ---------- Tastenkürzel ---------- */

    shortcut(event) {
        if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }
        if (event.target instanceof Element && event.target.closest('input, textarea, select, [contenteditable], [role="slider"], .community-composer, dialog')) {
            return;
        }
        const selected = this.selected();
        switch (event.key) {
            case 'j':
                this.select(1);
                break;
            case 'k':
                this.select(-1);
                break;
            case 'r':
                this.element.querySelector('[data-action~="community-composer#replyTopic"]')?.click();
                break;
            case 'R':
                (selected ?? this.postElement(this.current))?.querySelector('[data-action~="community-composer#reply"]')?.click();
                break;
            case 'l':
                selected?.querySelector('[data-shortcut="like"]')?.click();
                break;
            case 'b':
                selected?.querySelector('[data-shortcut="bookmark"]')?.click();
                break;
            case 'q':
                (selected ?? this.postElement(this.current))?.querySelector('[data-shortcut="quote"]')?.click();
                break;
            case 'Escape':
                if (!selected) {
                    return;
                }
                selected.removeAttribute('data-selected');
                break;
            default:
                return;
        }
        event.preventDefault();
    }

    selected() {
        return this.postTargets.find((post) => post.hasAttribute('data-selected')) ?? null;
    }

    select(step) {
        const posts = this.postTargets;
        const selected = this.selected();
        let index = selected ? posts.indexOf(selected) + step : posts.indexOf(this.postElement(this.current));
        index = Math.min(posts.length - 1, Math.max(0, index));
        const post = posts[index];
        if (!post) {
            return;
        }
        selected?.removeAttribute('data-selected');
        post.setAttribute('data-selected', '');
        post.scrollIntoView({ block: 'start', behavior: 'instant' });
        this.focusPost(post);
    }

    /* ---------- Hilfen ---------- */

    announce(text) {
        if (this.hasStatusTarget) {
            this.statusTarget.textContent = '';
            setTimeout(() => {
                this.statusTarget.textContent = text;
            }, 50);
        }
    }

    postElement(number, nearest = false) {
        const element = document.getElementById(`post-${number}`);
        if (element || !nearest) {
            return element;
        }

        return this.postTargets.find((post) => Number(post.dataset.number) >= number) ?? this.postTargets.at(-1) ?? null;
    }

    indexOf(number) {
        const stream = this.streamValue;
        const index = this.lastIndexWhere(stream, (value) => value <= number);

        return Math.max(0, index);
    }

    firstNumber() {
        return this.postTargets.length > 0 ? Number(this.postTargets[0].dataset.number) : 0;
    }

    lastNumber() {
        return this.postTargets.length > 0 ? Number(this.postTargets.at(-1).dataset.number) : 0;
    }

    minNumber() {
        return this.streamValue[0] ?? 1;
    }

    maxNumber() {
        return this.streamValue.at(-1) ?? 1;
    }
}
