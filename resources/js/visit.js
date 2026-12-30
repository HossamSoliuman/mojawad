/**
 * Tells the site how a visit goes, for the Visits page of the admin: the pages
 * opened and how fast they came up, what was played and searched, and what
 * went wrong. It knows the visitor only by a random id kept in this browser.
 *
 * Runs only where the layout prints the `visit-endpoint` meta tag, which it
 * does not do for the admin's own visits.
 */

const VISITOR_KEY = 'mojawad_visitor';
const VISIT_KEY = 'mojawad_visit';
const VISIT_GAP_MS = 30 * 60 * 1000;
const TICK_MS = 5000;
const FLUSH_MS = 30000;
const IDLE_MS = 60000;
const SOUND_TIMEOUT_MS = 20000;
const STALL_MS = 500;
const GAVE_UP_MS = 2000;
const SAME_CLICK_MS = 1000;
const SEARCH_SETTLE_MS = 1500;
const MAX_ERRORS_PER_PAGE = 3;

const uuid = () => {
    if (window.crypto?.randomUUID) return crypto.randomUUID();
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = [...bytes].map((b) => b.toString(16).padStart(2, '0')).join('');
    return hex.replace(/^(.{8})(.{4})(.{4})(.{4})(.{12})$/, '$1-$2-$3-$4-$5');
};

const memory = {};
const store = {
    get(key) {
        try { return JSON.parse(localStorage.getItem(key)) ?? memory[key] ?? null; } catch (e) { return memory[key] ?? null; }
    },
    set(key, value) {
        memory[key] = value;
        try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* private mode */ }
    },
};

function start(endpoint) {
    let visit = null;
    let page = null;
    let pages = new Map();
    let listened = new Map();
    let events = [];
    let lastActivity = Date.now();
    let lastTick = performance.now();
    let lastFlush = 0;

    // ── Visit ────────────────────────────────────────────────────────────
    const visitor = () => {
        let id = store.get(VISITOR_KEY);
        if (typeof id !== 'string') {
            id = uuid();
            store.set(VISITOR_KEY, id);
        }
        return id;
    };

    const origin = () => {
        const query = new URLSearchParams(location.search);
        let referrer = '';
        try { referrer = new URL(document.referrer).host || new URL(document.referrer).pathname.replace(/^\/+/, ''); } catch (e) { /* none */ }
        if (referrer === location.host) referrer = '';
        const clicked = query.has('fbclid') ? 'facebook' : (query.has('gclid') ? 'google' : '');
        const installed = !referrer && matchMedia('(display-mode: standalone)').matches ? 'app' : '';
        return {
            referrer: referrer.slice(0, 190),
            source: (query.get('utm_source') || clicked || installed).slice(0, 80),
            campaign: (query.get('utm_campaign') || '').slice(0, 80),
        };
    };

    /** Keeps the visit going, or opens a new one after a long silence. */
    const touch = (arriving = false) => {
        const now = Date.now();
        visit = store.get(VISIT_KEY);
        const fresh = !visit?.key || now - visit.at > VISIT_GAP_MS;
        if (fresh) {
            visit = { key: uuid(), ...(arriving ? origin() : { referrer: '', source: '', campaign: '' }) };
        }
        visit.at = now;
        store.set(VISIT_KEY, visit);
        return fresh;
    };

    // ── Pages ────────────────────────────────────────────────────────────
    const openPage = (soft, timings = {}) => {
        page = { key: uuid(), path: location.pathname.slice(0, 255), soft, seconds: 0, errors: 0, slowest: [], taps: 0, timings };
        pages.set(page.key, page);
    };

    const changed = (target = page) => { if (target) pages.set(target.key, target); };

    /** Someone is here: a visit that had gone silent starts over on this page. */
    const active = () => {
        lastActivity = Date.now();
        if (Date.now() - (visit?.at ?? 0) > VISIT_GAP_MS && touch()) {
            openPage(true);
            flush();
        }
    };

    const watch = (type, callback, options = {}) => {
        try {
            new PerformanceObserver((list) => list.getEntries().forEach(callback)).observe({ type, buffered: true, ...options });
        } catch (e) { /* this browser does not measure it */ }
    };

    const measureLoad = (first) => {
        // A page opened in a background tab is not timed: nobody was waiting for it.
        if (document.visibilityState === 'hidden') return;
        const begun = () => performance.getEntriesByType('navigation')[0]?.activationStart ?? 0;
        const since = (time) => Math.max(0, Math.round(time - begun()));
        const set = (name, value) => { first.timings[name] = value; changed(first); };

        const navigation = performance.getEntriesByType('navigation')[0];
        if (navigation?.responseStart > 0) set('ttfb_ms', since(navigation.responseStart));
        watch('paint', (entry) => { if (entry.name === 'first-contentful-paint') set('fcp_ms', since(entry.startTime)); });
        watch('largest-contentful-paint', (entry) => { if (page === first) set('lcp_ms', since(entry.startTime)); });

        let windowScore = 0;
        let windowStart = 0;
        let windowEnd = 0;
        if (PerformanceObserver.supportedEntryTypes?.includes('layout-shift')) set('cls', 0);
        watch('layout-shift', (entry) => {
            if (entry.hadRecentInput || page !== first) return;
            const joins = entry.startTime - windowEnd < 1000 && entry.startTime - windowStart < 5000;
            if (!joins) { windowStart = entry.startTime; windowScore = 0; }
            windowEnd = entry.startTime;
            windowScore += entry.value;
            if (windowScore > first.timings.cls) set('cls', Math.min(100, Math.round(windowScore * 1000) / 1000));
        });
    };

    // The slowest answer to a tap or key, leaving out one in fifty.
    const measureTaps = () => watch('event', (entry) => {
        if (!entry.interactionId || !page) return;
        const known = page.slowest.find((tap) => tap.id === entry.interactionId);
        if (known) {
            known.ms = Math.max(known.ms, entry.duration);
        } else {
            page.taps++;
            page.slowest.push({ id: entry.interactionId, ms: entry.duration });
        }
        page.slowest.sort((a, b) => b.ms - a.ms).splice(10);
        page.timings.inp_ms = Math.round(page.slowest[Math.min(page.slowest.length - 1, Math.floor(page.taps / 50))].ms);
        changed();
    }, { durationThreshold: 16 });

    // ── What happened ────────────────────────────────────────────────────
    const note = (name, { tilawa = null, label = null, value = null } = {}) => {
        events.push({
            name,
            tilawa: Number(tilawa) || null,
            label: label ? String(label).slice(0, 190) : null,
            value: value === null ? null : Math.min(600000, Math.max(0, Math.round(value))),
            path: page?.path ?? null,
        });
    };

    // ── Listening ────────────────────────────────────────────────────────
    const hear = (tilawa, seconds) => {
        if (seconds > 0) listened.set(tilawa, (listened.get(tilawa) ?? 0) + seconds);
    };

    let waitingFor = null; // the play that has not been heard yet
    let settled = null; // the recitation whose play has been counted
    let position = null; // { src, time } at the last tick
    let silentSince = 0;
    let soughtAt = -Infinity;
    let radioOn = false;

    const playing = () => window._nowPlaying?.id ?? null;

    const settle = (value, failure = null) => {
        if (!waitingFor) return;
        note('play', { tilawa: waitingFor.tilawa, label: waitingFor.radio ? 'radio' : null, value });
        if (failure) note('audio_error', { tilawa: waitingFor.tilawa, label: failure });
        settled = waitingFor.radio ? null : waitingFor.tilawa;
        waitingFor = null;
    };

    const failure = (audio) => ({ 1: 'aborted', 2: 'network', 3: 'decode', 4: 'unavailable' })[audio.error?.code] ?? 'unavailable';

    const hookPlayer = () => {
        const audio = window.globalAudio;
        if (!audio || audio._visitHooked) return;
        audio._visitHooked = true;

        audio.addEventListener('play', () => {
            active();
            // The player's own listener comes first and has named the recitation.
            const id = playing();
            if (id && id !== settled) waitingFor = { tilawa: id, at: performance.now() };
        });
        audio.addEventListener('playing', () => {
            if (waitingFor && !waitingFor.radio) settle(performance.now() - waitingFor.at);
            if (silentSince) {
                const silence = performance.now() - silentSince;
                if (silence >= STALL_MS) note('stall', { tilawa: playing(), value: silence });
                silentSince = 0;
            }
        });
        audio.addEventListener('seeking', () => { soughtAt = performance.now(); });
        audio.addEventListener('waiting', () => {
            const seeking = audio.seeking || performance.now() - soughtAt < 1000;
            if (!waitingFor && !seeking && !audio.paused) silentSince = performance.now();
        });
        audio.addEventListener('pause', () => {
            silentSince = 0;
            // Stopped before a sound came out: a quick change of mind does not
            // count, a real wait is a play that was never heard.
            if (waitingFor && !waitingFor.radio) {
                if (performance.now() - waitingFor.at >= GAVE_UP_MS) settle(null); else waitingFor = null;
            }
            tick();
        });
        // Still comes through when a locked phone holds the timer back.
        audio.addEventListener('timeupdate', () => { if (performance.now() - lastTick > TICK_MS) tick(); });
        audio.addEventListener('emptied', () => { silentSince = 0; });
        audio.addEventListener('ended', () => { settled = null; });
        audio.addEventListener('error', () => {
            if (waitingFor && !waitingFor.radio) {
                settle(null, failure(audio));
            } else if (silentSince) {
                note('audio_error', { tilawa: playing(), label: failure(audio) });
                silentSince = 0;
            }
        });
    };

    window.addEventListener('quran-radio-state', ({ detail }) => {
        if (detail.active && !radioOn) waitingFor = { radio: true, tilawa: null, at: performance.now() };
        radioOn = detail.active;
        if (!waitingFor?.radio) return;
        if (detail.live) settle(performance.now() - waitingFor.at);
        else if (!detail.active) settle(null);
    });

    /**
     * The player's own clock tells how much was heard even when a locked phone
     * had put this timer to sleep; the wall clock keeps a jump ahead from
     * counting as listening.
     */
    const tick = () => {
        const now = performance.now();
        const elapsed = (now - lastTick) / 1000;
        lastTick = now;
        hookPlayer();

        const audio = window.globalAudio;
        if (audio?.src) {
            const same = position?.src === audio.src;
            const heard = same ? (audio.currentTime - position.time) / (audio.playbackRate || 1) : 0;
            if (heard > 0) hear(playing(), Math.min(heard, elapsed));
            position = { src: audio.src, time: audio.currentTime };
        }
        if (window._quranRadio?.wanted && window._quranRadio.sounding) hear(null, Math.min(elapsed, 90));

        if (waitingFor && now - waitingFor.at > SOUND_TIMEOUT_MS) settle(null, 'timeout');

        if (document.visibilityState === 'visible' && Date.now() - lastActivity < IDLE_MS && page) {
            page.seconds += Math.min(elapsed, TICK_MS * 2 / 1000);
            changed();
        }
        if (now - lastFlush > FLUSH_MS) flush();
    };

    // ── Sending ──────────────────────────────────────────────────────────
    const flush = (leaving = false) => {
        lastFlush = performance.now();
        const stretches = [...listened].map(([tilawa, seconds]) => ({ tilawa, seconds: Math.round(seconds) })).filter((s) => s.seconds >= 1);
        if (!pages.size && !stretches.length && !events.length) return;
        if (touch()) {
            openPage(true);
        } else if (page) {
            changed(); // names the page in every batch, so a lost first one does not lose the visit
        }

        const batch = {
            visit: visit.key,
            visitor: visitor(),
            timezone: Intl.DateTimeFormat().resolvedOptions().timeZone || '',
            hour: new Date().getHours(),
            touch: navigator.maxTouchPoints > 1,
            referrer: visit.referrer,
            source: visit.source,
            campaign: visit.campaign,
            pages: [...pages.values()].slice(-20).map((p) => ({ key: p.key, path: p.path, soft: p.soft, seconds: Math.round(p.seconds), ...p.timings })),
            listened: stretches.slice(0, 20).map((s) => ({ ...s, seconds: Math.min(7200, s.seconds) })),
            events: events.slice(0, 50),
        };
        pages = new Map();
        listened = new Map();
        events = [];

        const body = JSON.stringify(batch);
        if (leaving && navigator.sendBeacon?.(endpoint, new Blob([body], { type: 'application/json' }))) return;
        fetch(endpoint, {
            method: 'POST',
            keepalive: true,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body,
        }).catch(() => {});
    };

    // ── Wiring ───────────────────────────────────────────────────────────
    touch(true);
    openPage(false);
    measureLoad(page);
    measureTaps();
    hookPlayer();
    setTimeout(flush, 3000); // late enough for the first page's timings
    setInterval(tick, TICK_MS);

    let leftAt = 0;
    document.addEventListener('livewire:navigate', () => { tick(); leftAt = performance.now(); });
    document.addEventListener('livewire:navigated', () => {
        if (!leftAt) return; // also fires for the first page
        const ready = performance.now() - leftAt;
        leftAt = 0;
        touch();
        openPage(true, { ready_ms: Math.min(600000, Math.round(ready)) });
        active();
        setTimeout(flush, 1000);
    });
    window.addEventListener('pageshow', (event) => { if (event.persisted) { touch(); openPage(true); active(); } });
    document.addEventListener('visibilitychange', () => {
        tick();
        if (document.visibilityState === 'hidden') flush(true); else active();
    });
    window.addEventListener('pagehide', () => { tick(); flush(true); });
    ['pointerdown', 'keydown', 'touchstart', 'wheel', 'scroll', 'pointermove'].forEach((type) => {
        window.addEventListener(type, active, { passive: true, capture: true });
    });

    // Each change is announced twice, once by the page and once by Livewire.
    let lastChange = { name: null, at: 0 };
    const onChange = (event, name, flag) => window.addEventListener(event, ({ detail }) => {
        if (!detail?.[flag] || (lastChange.name === name && performance.now() - lastChange.at < SAME_CLICK_MS)) return;
        lastChange = { name, at: performance.now() };
        note(name, { tilawa: name === 'follow' ? null : detail.id });
    });
    onChange('tilawa-like-changed', 'like', 'liked');
    onChange('tilawa-save-changed', 'save', 'saved');
    onChange('qari-follow-changed', 'follow', 'following');
    window.addEventListener('site-shared', () => note('share'));
    document.addEventListener('click', (event) => {
        const link = event.target.closest?.('a[href*="/tilawa/"][href$="/download"]');
        if (link && window._likeEnabled) note('download', { tilawa: link.dataset.tilawa ?? playing() });
    }, true);

    let searchTimer = null;
    window.addEventListener('site-searched', ({ detail }) => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => note('search', { label: detail.q, value: detail.count }), SEARCH_SETTLE_MS);
    });

    const broken = (message, file = '') => {
        const ours = !file || file.startsWith(location.origin);
        if (!message || !ours || !page || page.errors >= MAX_ERRORS_PER_PAGE || /^Script error|ResizeObserver loop/.test(message)) return;
        page.errors++;
        note('page_error', { label: message });
    };
    window.addEventListener('error', (event) => { if (event.message) broken(event.message, event.filename); });
    window.addEventListener('unhandledrejection', ({ reason }) => {
        if (reason instanceof Error && reason.name !== 'AbortError' && !/extension:\/\//.test(reason.stack ?? '')) broken(`${reason.name}: ${reason.message}`);
    });
}

const endpoint = document.querySelector('meta[name="visit-endpoint"]')?.content;

if (endpoint && !navigator.webdriver) start(endpoint);
