/**
 * The short editor. A short is the stretch of its recitation between `in`
 * and `out` with the cut ranges taken out. Two players share the playhead: a
 * server-made copy of the cut short, which every tab plays, and the whole
 * recitation, opened only on the Audio tab where the stretch is chosen.
 */

const PEAK_RATE = 100;
const MIN_SPAN = 1.5;
const SNAP_PX = 8;
const HISTORY_LIMIT = 150;
const SAVE_DELAY = 900;
const PREVIEW_DELAY = 450;
const POLL_DELAY = 2500;
const LINE_GAP = 1.6;
const HOLD = 6;
const HOLD_SINGLE = 1.2;
const WORD_LEAD = 0.3;
const MAX_LEAD = 0.8;
const WORD_EASE = 0.3;
const LINE_FADE_IN = 0.45;
const LINE_FADE_OUT = 0.4;
const SINGLE_FADE_IN = 0.24;
const SINGLE_FADE_OUT = 0.14;
const LAST_WORD_LIT = 0.25;
const SWAP_FADE = 0.25;

/**
 * Opacity of a line or word at a moment, the same envelope the render's
 * \fade tags draw: fades kept under 40% of the span.
 */
function envelopeOpacity(time, from, to, fadeIn, fadeOut) {
    const length = Math.max(0.001, to - from);
    const rise = (time - from) / Math.max(0.001, Math.min(fadeIn, length * 0.4));
    const fall = (to - time) / Math.max(0.001, Math.min(fadeOut, length * 0.4));

    return Math.max(0, Math.min(1, rise, fall));
}
const MIN_REGION = 0.5;
const MIN_CUT = 0.05;
const MIN_WORD = 0.05;
const SCOPE_MIN = 3.5;
const SCOPE_PAD = 1.2;
const SCOPE_LANE = 34;
const SCOPE_RULER = 18;

const INDIC = { '٠': '0', '١': '1', '٢': '2', '٣': '3', '٤': '4', '٥': '5', '٦': '6', '٧': '7', '٨': '8', '٩': '9', '٫': '.', '،': ',' };

const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

const round3 = (value) => Math.round(value * 1000) / 1000;

/**
 * How long a word takes to light up, the same as the render: done by the
 * time the reciter starts it, but never so quick that it flashes.
 */
const easeFor = (lead) => Math.max(0.12, Math.min(WORD_EASE, lead));

function shortEditor(config, i18n) {
    let peaks = null;
    let pauses = [];
    let srcAudio = null;
    let shortAudio = null;
    let frame = null;
    let drag = null;
    let saveTimer = null;
    let previewTimer = null;
    let pollTimer = null;
    let clockTimer = null;
    let drawQueued = false;
    let saving = false;
    let saveAgain = false;
    let wire = null;
    let engine = null;
    let stopAt = null;
    let previewKey = null;
    let linesCache = { key: null, lines: [] };
    let stageKey = '';
    let observer = null;
    let loopId = 0;
    let recitationOpen = false;
    let loadingKey = null;
    let shortUrl = null;
    let shortPeaks = null;
    let waitingFrom = null;
    let gesture = null;

    return {
        config,
        i18n,
        edit: { in: config.edit.in, out: config.edit.out, cuts: config.edit.cuts.map((cut) => [cut[0], cut[1]]) },
        look: JSON.parse(JSON.stringify(config.look)),
        words: (config.words || []).map((word) => ({ ...word })),
        wordsRev: 0,
        subtitles: { state: config.subtitles.state, error: config.subtitles.error, covered: config.subtitles.covered },
        backgrounds: config.backgrounds,
        tab: 'audio',
        view: { start: 0, end: 60 },
        playhead: config.edit.in,
        playing: false,
        selection: null,
        selectedCut: null,
        cutMark: null,
        hoverTime: null,
        snap: true,
        pauseKeep: 0.35,
        history: [],
        future: [],
        saveState: 'saved',
        previewLoading: false,
        waiting: false,
        peaksReady: false,
        peaksFailed: false,
        currentWordId: null,
        currentLine: null,
        stageScale: 0.25,
        tap: { on: false, index: 0 },
        pickedWord: null,
        scope: { start: 0, end: SCOPE_MIN },
        scopeHover: null,
        rate: 1,
        shiftScope: 'all',
        fitting: false,
        making: false,
        uploading: false,
        confirmDiscard: false,
        removingBackground: null,
        shortcutsOpen: false,
        workingSince: null,
        now: Date.now(),

        // ── Setup ───────────────────────────────────────────────────

        init() {
            wire = this.$wire;
            frame = config.frame;

            srcAudio = new Audio();
            shortAudio = new Audio();
            shortAudio.preload = 'auto';

            this.normalizeEdit();
            this.fitRegion(false);
            this.schedulePreview(0);

            if (this.tab === 'audio') {
                this.openRecitation();
            }

            observer = new ResizeObserver(() => this.resize());
            observer.observe(this.$refs.track);
            observer.observe(this.$refs.overview);
            observer.observe(this.$refs.stage);
            observer.observe(this.$refs.scope);

            this.$watch('look', () => {
                this.markDirty();
                this.updateStage(true);
            });
            this.$watch('view', () => this.requestDraw());
            this.$watch('wordsRev', () => this.requestDraw());
            this.$watch('pickedWord', () => this.fitScope(true));
            this.$watch('scope', () => {
                this.requestDraw();
                this.updateHeads();
            });
            this.$watch('tab', (tab) => {
                if (tab === 'audio') {
                    this.openRecitation();
                } else {
                    this.stayInShort();
                }

                if (tab === 'timing' && this.words.length) {
                    this.ensurePicked();
                    this.fitScope();
                }

                this.$nextTick(() => this.resize());
            });

            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'hidden' && this.saveState !== 'saved') {
                    this.saveNow();
                }
            });

            if (this.subtitles.state === 'working') {
                this.pollSubtitles();
            }

            this.$nextTick(() => {
                this.resize();
                this.updateHeads();
                this.updateStage(true);
            });
        },

        destroy() {
            this.pause();
            observer?.disconnect();

            if (shortUrl) {
                URL.revokeObjectURL(shortUrl);
            }
        },

        /**
         * The whole recitation, its sound and its waveform, is fetched once
         * and only when the short is being chosen from it.
         */
        openRecitation() {
            if (recitationOpen) {
                return;
            }

            recitationOpen = true;
            srcAudio.preload = 'auto';
            srcAudio.src = config.tilawa.audio;
            this.loadPeaks();
        },

        async loadPeaks() {
            try {
                const response = await fetch(config.tilawa.peaks, { credentials: 'same-origin' });

                if (! response.ok) {
                    throw new Error(response.statusText);
                }

                peaks = new Uint8Array(await response.arrayBuffer());
                pauses = this.detectPauses(peaks);
                this.peaksReady = true;
                this.requestDraw();
            } catch (error) {
                this.peaksFailed = true;
            }
        },

        /**
         * Quiet stretches of at least 0.45s, well under the reciter's voice
         * level (the 80th percentile of the envelope, less 10 dB).
         */
        detectPauses(values) {
            const sample = [];

            for (let i = 0; i < values.length; i += 7) {
                sample.push(values[i]);
            }

            sample.sort((a, b) => a - b);

            const voice = sample[Math.floor(sample.length * 0.8)] || 1;
            const threshold = voice * 0.316;
            const found = [];
            let open = null;

            for (let i = 0; i < values.length; i++) {
                if (values[i] < threshold) {
                    if (open === null) {
                        open = i;
                    }
                } else if (open !== null) {
                    found.push([open, i]);
                    open = null;
                }
            }

            if (open !== null) {
                found.push([open, values.length]);
            }

            const merged = [];

            for (const stretch of found) {
                const last = merged[merged.length - 1];

                if (last && stretch[0] - last[1] <= 15) {
                    last[1] = stretch[1];
                } else {
                    merged.push([...stretch]);
                }
            }

            return merged
                .filter((stretch) => stretch[1] - stretch[0] >= 45)
                .map((stretch) => [stretch[0] / PEAK_RATE, stretch[1] / PEAK_RATE]);
        },

        resize() {
            const dpr = window.devicePixelRatio || 1;

            for (const [ref, canvasRef] of [['track', 'wave'], ['overview', 'overviewCanvas']]) {
                const box = this.$refs[ref].getBoundingClientRect();
                const canvas = this.$refs[canvasRef];

                canvas.width = Math.max(1, Math.round(box.width * dpr));
                canvas.height = Math.max(1, Math.round(box.height * dpr));
                canvas.style.width = box.width + 'px';
                canvas.style.height = box.height + 'px';
            }

            const scopeBox = this.$refs.scope.getBoundingClientRect();

            if (scopeBox.width > 0) {
                const canvas = this.$refs.scopeCanvas;

                canvas.width = Math.round(scopeBox.width * dpr);
                canvas.height = Math.round(scopeBox.height * dpr);
                canvas.style.width = scopeBox.width + 'px';
                canvas.style.height = scopeBox.height + 'px';
            }

            this.stageScale = this.$refs.stage.getBoundingClientRect().width / frame.width;
            this.requestDraw();
            this.updateHeads();
        },

        // ── The cut ─────────────────────────────────────────────────

        segments() {
            const segments = [];
            let cursor = this.edit.in;

            for (const [from, to] of this.edit.cuts) {
                if (from > cursor) {
                    segments.push([cursor, from]);
                }

                cursor = Math.max(cursor, to);
            }

            if (this.edit.out > cursor) {
                segments.push([cursor, this.edit.out]);
            }

            return segments;
        },

        shortLength() {
            return this.segments().reduce((sum, [from, to]) => sum + to - from, 0);
        },

        toOutput(time) {
            let offset = 0;

            for (const [from, to] of this.segments()) {
                if (time >= from && time <= to) {
                    return offset + time - from;
                }

                offset += to - from;
            }

            return null;
        },

        toSource(output) {
            let offset = 0;
            const segments = this.segments();

            for (const [from, to] of segments) {
                if (output < offset + to - from) {
                    return from + Math.max(0, output - offset);
                }

                offset += to - from;
            }

            return segments.length ? segments[segments.length - 1][1] : this.edit.in;
        },

        outputSpan(from, to) {
            let start = null;
            let end = null;
            let offset = 0;

            for (const [segmentFrom, segmentTo] of this.segments()) {
                const overlapFrom = Math.max(from, segmentFrom);
                const overlapTo = Math.min(to, segmentTo);

                if (overlapTo > overlapFrom) {
                    if (start === null) {
                        start = offset + overlapFrom - segmentFrom;
                    }

                    end = offset + overlapTo - segmentFrom;
                }

                offset += segmentTo - segmentFrom;
            }

            return start === null ? null : [start, end];
        },

        cutAt(time) {
            return this.edit.cuts.find(([from, to]) => time >= from && time < to) || null;
        },

        inRegion(time) {
            return time >= this.edit.in - 0.001 && time < this.edit.out;
        },

        editKey() {
            return JSON.stringify([round3(this.edit.in), round3(this.edit.out), this.edit.cuts.map((cut) => [round3(cut[0]), round3(cut[1])])]);
        },

        lengthState() {
            const length = this.shortLength();

            if (length > config.maxLength + 0.01) {
                return 'long';
            }

            return length < config.minLength ? 'short' : 'ok';
        },

        lengthNote() {
            const state = this.lengthState();

            if (state === 'long') {
                return i18n.tooLong + ' · ' + (this.shortLength() - config.maxLength).toFixed(1) + 's';
            }

            return state === 'short' ? i18n.tooShort : '/ ' + config.maxLength + 's';
        },

        normalizeEdit() {
            const total = config.tilawa.duration;

            this.edit.in = round3(clamp(this.edit.in, 0, Math.max(0, total - MIN_REGION)));
            this.edit.out = round3(clamp(this.edit.out, this.edit.in + MIN_REGION, total));

            const cuts = this.edit.cuts
                .map(([a, b]) => [clamp(Math.min(a, b), this.edit.in, this.edit.out), clamp(Math.max(a, b), this.edit.in, this.edit.out)])
                .filter(([a, b]) => b - a >= MIN_CUT)
                .sort((a, b) => a[0] - b[0]);
            const merged = [];

            for (const cut of cuts) {
                const last = merged[merged.length - 1];

                if (last && cut[0] <= last[1] + 0.02) {
                    last[1] = Math.max(last[1], cut[1]);
                } else {
                    merged.push([round3(cut[0]), round3(cut[1])]);
                }
            }

            this.edit.cuts = merged.map(([a, b]) => [round3(a), round3(b)]);

            if (this.selectedCut !== null && this.selectedCut >= this.edit.cuts.length) {
                this.selectedCut = null;
            }
        },

        // ── History ─────────────────────────────────────────────────

        snapshot() {
            this.history.push(JSON.stringify({ edit: this.edit, words: this.words }));

            if (this.history.length > HISTORY_LIMIT) {
                this.history.shift();
            }

            this.future = [];
        },

        change(mutate) {
            this.snapshot();
            mutate();
            this.afterEdit();
        },

        afterEdit() {
            this.normalizeEdit();
            this.touchWords(false);
            this.markDirty();
            this.schedulePreview();
            this.requestDraw();
            this.updateStage(true);
        },

        restore(state) {
            const parsed = JSON.parse(state);

            this.edit = parsed.edit;
            this.words = parsed.words;
            this.selectedCut = null;

            if (this.pickedWord !== null && ! this.words[this.pickedWord]) {
                this.pickedWord = null;
            }

            this.selection = null;
            this.afterEdit();
        },

        undo() {
            if (! this.history.length) {
                return this.toast(i18n.nothingToUndo, 'error');
            }

            this.future.push(JSON.stringify({ edit: this.edit, words: this.words }));
            this.restore(this.history.pop());
            this.toast(i18n.undone);
        },

        redo() {
            if (! this.future.length) {
                return this.toast(i18n.nothingToRedo, 'error');
            }

            this.history.push(JSON.stringify({ edit: this.edit, words: this.words }));
            this.restore(this.future.pop());
            this.toast(i18n.redone);
        },

        // ── Saving ──────────────────────────────────────────────────

        payload() {
            const payload = {
                edit: { in: this.edit.in, out: this.edit.out, cuts: this.edit.cuts },
                look: this.look,
            };

            if (this.subtitles.state !== 'working') {
                payload.words = this.words;
            }

            return JSON.parse(JSON.stringify(payload));
        },

        markDirty() {
            this.saveState = 'dirty';
            clearTimeout(saveTimer);
            saveTimer = setTimeout(() => this.saveNow(), SAVE_DELAY);
        },

        touchLook() {
            this.markDirty();
        },

        async saveNow() {
            clearTimeout(saveTimer);

            if (saving) {
                saveAgain = true;

                return;
            }

            saving = true;
            this.saveState = 'saving';

            try {
                await wire.save(this.payload());
                this.saveState = saveAgain ? 'dirty' : 'saved';
            } catch (error) {
                this.saveState = 'error';
                saveTimer = setTimeout(() => this.saveNow(), 4000);
            } finally {
                saving = false;

                if (saveAgain) {
                    saveAgain = false;
                    this.saveNow();
                }
            }
        },

        saveLabel() {
            return {
                saved: i18n.saved,
                saving: i18n.saving,
                dirty: i18n.unsaved,
                error: i18n.saveFailed,
            }[this.saveState];
        },

        async make() {
            if (this.making) {
                return;
            }

            this.pause();
            this.making = true;
            clearTimeout(saveTimer);

            try {
                await wire.make(this.payload());
            } finally {
                this.making = false;
            }
        },

        discardDraft() {
            clearTimeout(saveTimer);
            wire.discard();
        },

        // ── Preview audio ───────────────────────────────────────────

        schedulePreview(delay = PREVIEW_DELAY) {
            const key = this.editKey();

            clearTimeout(previewTimer);

            if (key === previewKey || key === loadingKey) {
                return;
            }

            if (engine === 'short') {
                this.pause();
            }

            previewTimer = setTimeout(() => this.loadPreview(key), delay);
        },

        async loadPreview(key) {
            if (this.shortLength() <= 0) {
                return;
            }

            loadingKey = key;
            this.previewLoading = true;

            try {
                const url = await wire.previewAudio({ in: this.edit.in, out: this.edit.out, cuts: this.edit.cuts });

                if (url && key === this.editKey()) {
                    await this.openShort(url);
                    previewKey = key;
                }
            } finally {
                if (loadingKey === key) {
                    loadingKey = null;
                    this.previewLoading = false;
                }

                if (this.waiting && key === this.editKey()) {
                    this.playWaiting();
                }

                this.requestDraw();
            }
        },

        /**
         * Take the cut short into memory: the player seeks in it instantly
         * and its waveform is read from the very sound being played.
         */
        async openShort(url) {
            shortPeaks = null;

            try {
                const response = await fetch(url);

                if (! response.ok) {
                    throw new Error(response.statusText);
                }

                const bytes = await response.arrayBuffer();
                const previous = shortUrl;

                shortUrl = URL.createObjectURL(new Blob([bytes], { type: 'audio/mpeg' }));
                shortAudio.src = shortUrl;

                if (previous) {
                    URL.revokeObjectURL(previous);
                }

                shortPeaks = this.readPeaks(await new OfflineAudioContext(1, 1, 22050).decodeAudioData(bytes));
            } catch (error) {
                if (! shortAudio.src || shortAudio.src !== shortUrl) {
                    shortAudio.src = url;
                }
            }
        },

        /**
         * Loudness of every 10ms of the short, from 0 to 1.
         */
        readPeaks(buffer) {
            const samples = buffer.getChannelData(0);
            const size = Math.round(buffer.sampleRate / PEAK_RATE);
            const levels = new Float32Array(Math.ceil(samples.length / size));
            let loudest = 0.001;

            for (let i = 0; i < levels.length; i++) {
                const end = Math.min(samples.length, (i + 1) * size);
                let sum = 0;

                for (let n = i * size; n < end; n++) {
                    sum += samples[n] * samples[n];
                }

                levels[i] = Math.sqrt(sum / size);
                loudest = Math.max(loudest, levels[i]);
            }

            return levels.map((level) => level / loudest);
        },

        previewReady() {
            return previewKey !== null && previewKey === this.editKey();
        },

        // ── Playback ────────────────────────────────────────────────

        /**
         * One button for both: stop here, or go on from here.
         */
        togglePlay() {
            if (this.playing || this.waiting) {
                return this.pause();
            }

            if (Math.abs(this.playhead - this.edit.out) < 0.05) {
                return this.playShort();
            }

            this.play(this.playhead);
        },

        playShort() {
            this.pause();
            this.seek(this.edit.in);
            this.play(this.edit.in);
        },

        play(from) {
            if (this.inRegion(from)) {
                const output = this.toOutput(from) ?? this.toOutput(this.cutAt(from)?.[1] ?? from) ?? 0;

                if (this.previewReady()) {
                    return this.startShort(output);
                }

                if (this.tab !== 'audio') {
                    waitingFrom = output;
                    this.waiting = true;

                    return this.schedulePreview(0);
                }
            }

            this.startSource(from, this.inRegion(from) ? this.edit.out : null);
        },

        /**
         * Play was pressed before the short was ready; go now. Without a
         * preview the recitation itself is played over the same stretch.
         */
        playWaiting() {
            const output = waitingFrom ?? 0;

            this.waiting = false;
            waitingFrom = null;

            if (this.previewReady()) {
                return this.startShort(output);
            }

            this.startSource(this.toSource(output), this.edit.out);
        },

        startShort(output) {
            this.stopAudio();
            engine = 'short';
            stopAt = null;
            shortAudio.playbackRate = this.rate;

            if (Math.abs(shortAudio.currentTime - output) > 0.005) {
                shortAudio.currentTime = Math.max(0, output);
            }

            shortAudio.play().catch((error) => error.name === 'AbortError' || this.pause());
            this.playing = true;
            this.loop();
        },

        startSource(time, until = null) {
            this.openRecitation();
            this.stopAudio();
            engine = 'source';
            stopAt = until;
            srcAudio.playbackRate = this.rate;
            srcAudio.currentTime = clamp(time, 0, config.tilawa.duration);
            srcAudio.play().catch((error) => error.name === 'AbortError' || this.pause());
            this.playing = true;
            this.loop();
        },

        stopAudio() {
            srcAudio.pause();
            shortAudio.pause();
        },

        pause() {
            this.stopAudio();

            if (engine === 'short') {
                this.playhead = this.toSource(shortAudio.currentTime);
            }

            this.playing = false;
            this.waiting = false;
            waitingFrom = null;
            engine = null;
            stopAt = null;
            this.updateHeads();
            this.updateStage();
        },

        loop() {
            const id = ++loopId;
            const tick = () => {
                if (! this.playing || id !== loopId) {
                    return;
                }

                if (engine === 'short') {
                    const output = shortAudio.currentTime;

                    this.playhead = this.toSource(output);

                    if (shortAudio.ended || output >= this.shortLength() - 0.02) {
                        this.pause();
                        this.playhead = this.edit.out;
                    }
                } else if (engine === 'source') {
                    let time = srcAudio.currentTime;
                    const cut = this.inRegion(time) ? this.cutAt(time) : null;

                    if (cut) {
                        srcAudio.currentTime = cut[1];
                        time = cut[1];
                    }

                    this.playhead = time;

                    if ((stopAt !== null && time >= stopAt) || srcAudio.ended) {
                        const end = stopAt ?? time;

                        this.pause();
                        this.playhead = end;
                    }
                }

                this.followPlayhead();
                this.updateHeads();
                this.updateStage();

                requestAnimationFrame(tick);
            };

            requestAnimationFrame(tick);
        },

        seek(time) {
            this.playhead = clamp(time, 0, config.tilawa.duration);

            if (this.playing) {
                if (engine === 'short' && this.inRegion(this.playhead)) {
                    shortAudio.currentTime = this.toOutput(this.playhead) ?? this.toOutput(this.cutAt(this.playhead)?.[1]) ?? 0;
                } else {
                    this.play(this.playhead);
                }
            }

            this.ensureVisible(this.playhead);
            this.updateHeads();
            this.updateStage();
        },

        /**
         * Go to a moment on the short's own clock.
         */
        seekOutput(output) {
            const length = this.shortLength();

            this.seek(output >= length - 0.01 ? this.edit.out : this.toSource(clamp(output, 0, length)));
        },

        /**
         * Away from the Audio tab the playhead never leaves the short.
         */
        stayInShort() {
            if (engine === 'source') {
                this.pause();
            }

            if (! this.inRegion(this.playhead) && this.playhead !== this.edit.out) {
                this.seek(this.edit.in);
            }
        },

        outputNow() {
            if (engine === 'short') {
                return shortAudio.currentTime;
            }

            return this.toOutput(this.playhead);
        },

        // ── Timeline view ───────────────────────────────────────────

        span() {
            return this.view.end - this.view.start;
        },

        pct(time) {
            return (time - this.view.start) / this.span() * 100;
        },

        spanStyle(from, to) {
            const span = this.span();
            const a = Math.max(from, this.view.start - span);
            const b = Math.min(to, this.view.end + span);

            if (b <= a) {
                return 'display:none';
            }

            return `left:${this.pct(a)}%;width:${(b - a) / span * 100}%`;
        },

        overviewStyle(from, to) {
            const total = config.tilawa.duration || 1;

            return `left:${from / total * 100}%;width:${Math.max(0.15, (to - from) / total * 100)}%`;
        },

        setView(start, span) {
            const total = config.tilawa.duration;

            span = clamp(span, Math.min(MIN_SPAN, total), total);
            start = clamp(start, 0, Math.max(0, total - span));
            this.view = { start, end: start + span };
            this.updateHeads();
        },

        zoomBy(factor, center = null) {
            const span = this.span();
            const anchor = center ?? (this.playhead >= this.view.start && this.playhead <= this.view.end ? this.playhead : this.view.start + span / 2);
            const next = clamp(span * factor, Math.min(MIN_SPAN, config.tilawa.duration), config.tilawa.duration);

            this.setView(anchor - (anchor - this.view.start) * (next / span), next);
        },

        fitRegion(pad = true) {
            const length = this.edit.out - this.edit.in;
            const span = pad ? length * 1.12 + 2 : length * 1.25 + 4;

            this.setView(this.edit.in - (span - length) / 2, span);
        },

        fitAll() {
            this.setView(0, config.tilawa.duration);
        },

        ensureVisible(time) {
            const span = this.span();

            if (time < this.view.start || time > this.view.end) {
                this.setView(time - span * 0.2, span);
            }
        },

        followPlayhead() {
            const span = this.span();

            if (this.playhead > this.view.end - span * 0.04 || this.playhead < this.view.start) {
                this.setView(this.playhead - span * 0.1, span);
            }
        },

        timeAt(clientX, element = this.$refs.track) {
            const box = element.getBoundingClientRect();

            return this.view.start + clamp((clientX - box.left) / box.width, 0, 1) * this.span();
        },

        updateHeads() {
            const line = this.$refs.playheadLine;
            const inView = this.playhead >= this.view.start && this.playhead <= this.view.end;

            if (line) {
                line.style.display = inView ? 'block' : 'none';
                line.style.left = this.pct(this.playhead) + '%';
            }

            if (this.$refs.overviewHead) {
                this.$refs.overviewHead.style.left = (this.playhead / (config.tilawa.duration || 1) * 100) + '%';
            }

            if (this.$refs.scopeHead) {
                const inScope = this.playhead >= this.scope.start && this.playhead <= this.scope.end;

                this.$refs.scopeHead.style.display = inScope ? 'block' : 'none';
                this.$refs.scopeHead.style.left = this.scopePct(this.playhead) + '%';
            }

            if (this.$refs.srcTime) {
                this.$refs.srcTime.textContent = this.clock(this.playhead, 2);
            }

            if (this.$refs.outTime) {
                const output = this.outputNow();

                this.$refs.outTime.textContent = output === null ? '—' : this.clock(output, 1);

                if (output !== null && this.$refs.seek) {
                    this.$refs.seek.value = output;
                    this.$refs.seek.style.setProperty('--fill', output / (this.shortLength() || 1) * 100 + '%');
                }
            }
        },

        // ── Drawing ─────────────────────────────────────────────────

        requestDraw() {
            if (drawQueued) {
                return;
            }

            drawQueued = true;
            requestAnimationFrame(() => {
                drawQueued = false;

                if (this.tab === 'audio') {
                    this.drawWave();
                    this.drawOverview();
                }

                this.drawScope();
            });
        },

        colorAt(time) {
            if (time < this.edit.in || time > this.edit.out) {
                return 0;
            }

            return this.cutAt(time) ? 2 : 1;
        },

        drawColumns(canvas, start, end, top) {
            const context = canvas.getContext('2d');
            const width = canvas.width;
            const height = canvas.height;
            const middle = top + (height - top) / 2;
            const reach = (height - top) / 2 - 2;
            const palette = ['rgba(255,255,255,.2)', '#e9c46a', 'rgba(239,68,68,.55)'];
            const span = end - start;

            context.clearRect(0, 0, width, height);

            if (! peaks) {
                return context;
            }

            const runs = [[], [], []];

            for (let x = 0; x < width; x++) {
                const t0 = start + x / width * span;
                const t1 = start + (x + 1) / width * span;
                const from = Math.max(0, Math.floor(t0 * PEAK_RATE));
                const to = Math.min(peaks.length, Math.max(from + 1, Math.ceil(t1 * PEAK_RATE)));
                let peak = 0;

                for (let i = from; i < to; i++) {
                    if (peaks[i] > peak) {
                        peak = peaks[i];
                    }
                }

                const half = Math.max(0.5, peak / 255 * reach);

                runs[this.colorAt((t0 + t1) / 2)].push([x, middle - half, half * 2]);
            }

            runs.forEach((bars, index) => {
                context.fillStyle = palette[index];

                for (const [x, y, h] of bars) {
                    context.fillRect(x, y, 1, h);
                }
            });

            return context;
        },

        drawWave() {
            const canvas = this.$refs.wave;
            const dpr = window.devicePixelRatio || 1;
            const rulerHeight = Math.round(18 * dpr);
            const context = this.drawColumns(canvas, this.view.start, this.view.end, rulerHeight);
            const span = this.span();
            const width = canvas.width;
            const steps = [0.1, 0.2, 0.5, 1, 2, 5, 10, 15, 30, 60, 120, 300, 600, 900, 1800];
            const step = steps.find((candidate) => candidate / span * width >= 80 * dpr) ?? 1800;
            const decimals = step < 1 ? 1 : 0;

            context.fillStyle = 'rgba(255,255,255,.04)';
            context.fillRect(0, 0, width, rulerHeight);
            context.fillStyle = 'rgba(255,255,255,.45)';
            context.strokeStyle = 'rgba(255,255,255,.18)';
            context.font = `${10 * dpr}px system-ui, sans-serif`;
            context.textBaseline = 'middle';
            context.lineWidth = 1;

            for (let tick = Math.ceil(this.view.start / step) * step; tick <= this.view.end; tick += step) {
                const x = Math.round((tick - this.view.start) / span * width) + 0.5;

                context.beginPath();
                context.moveTo(x, rulerHeight - 6 * dpr);
                context.lineTo(x, rulerHeight);
                context.stroke();
                context.fillText(this.clock(tick, decimals), x + 4 * dpr, rulerHeight / 2);
            }
        },

        drawOverview() {
            this.drawColumns(this.$refs.overviewCanvas, 0, config.tilawa.duration, 0);
        },

        // ── Pauses ──────────────────────────────────────────────────

        regionPauses() {
            if (! this.peaksReady) {
                return [];
            }

            const keep = this.pauseKeep;

            return pauses
                .map(([from, to]) => [Math.max(from, this.edit.in), Math.min(to, this.edit.out)])
                .filter(([from, to]) => to - from > keep + 0.1)
                .map(([from, to]) => [from, to, this.uncutLength(from, to)])
                .filter(([, , kept]) => kept > keep + 0.1)
                .map(([from, to]) => [from, to]);
        },

        visiblePauses() {
            return this.regionPauses().filter(([from, to]) => to > this.view.start && from < this.view.end).slice(0, 400);
        },

        uncutLength(from, to) {
            let cut = 0;

            for (const [a, b] of this.edit.cuts) {
                cut += Math.max(0, Math.min(b, to) - Math.max(a, from));
            }

            return to - from - cut;
        },

        cutPause(pause, record = true) {
            const half = this.pauseKeep / 2;
            const range = [pause[0] + half, pause[1] - half];

            if (range[1] - range[0] < MIN_CUT) {
                return false;
            }

            if (record) {
                this.change(() => this.edit.cuts.push(range));
                this.toast(i18n.cutAdded);
            } else {
                this.edit.cuts.push(range);
            }

            return true;
        },

        shortenPauses() {
            const found = this.regionPauses();

            if (! found.length) {
                return this.toast(i18n.noPauses, 'error');
            }

            let count = 0;

            this.change(() => {
                for (const pause of found) {
                    count += this.cutPause(pause, false) ? 1 : 0;
                }
            });

            this.toast(i18n.pausesShortened.replace(':count', count));
        },

        // ── Cuts and bounds ─────────────────────────────────────────

        addCut(from, to) {
            if (Math.abs(to - from) < MIN_CUT) {
                return;
            }

            this.change(() => this.edit.cuts.push([Math.min(from, to), Math.max(from, to)]));
            this.toast(i18n.cutAdded);
        },

        cutKey() {
            if (this.selection) {
                return this.cutSelection();
            }

            if (this.cutMark === null) {
                this.cutMark = this.playhead;

                return this.toast(i18n.markCut);
            }

            this.addCut(this.cutMark, this.playhead);
            this.cutMark = null;
        },

        cutSelection() {
            if (! this.selection) {
                return this.toast(i18n.selectFirst, 'error');
            }

            this.addCut(this.selection.from, this.selection.to);
            this.selection = null;
        },

        keepSelection() {
            if (! this.selection) {
                return this.toast(i18n.selectFirst, 'error');
            }

            const { from, to } = this.selection;

            this.change(() => {
                this.edit.in = from;
                this.edit.out = to;
            });
            this.selection = null;
            this.toast(i18n.keptSelection);
        },

        playSelection() {
            if (! this.selection) {
                return this.toast(i18n.selectFirst, 'error');
            }

            this.startSource(this.selection.from, this.selection.to);
        },

        removeCut(index) {
            this.change(() => this.edit.cuts.splice(index, 1));
            this.selectedCut = null;
            this.toast(i18n.cutRemoved);
        },

        clearCuts() {
            this.change(() => {
                this.edit.cuts = [];
            });
            this.selectedCut = null;
        },

        selectCut(index) {
            this.selectedCut = index;
            this.ensureVisible(this.edit.cuts[index][0]);
        },

        hearCut(index) {
            const [from, to] = this.edit.cuts[index];

            this.selectedCut = index;
            this.startSource(Math.max(this.edit.in, from - 2), Math.min(this.edit.out, to + 2));
        },

        setBound(which, time) {
            this.change(() => {
                if (which === 'in') {
                    this.edit.in = clamp(time, 0, this.edit.out - MIN_REGION);
                } else {
                    this.edit.out = clamp(time, this.edit.in + MIN_REGION, config.tilawa.duration);
                }
            });
            this.toast(which === 'in' ? i18n.inSet : i18n.outSet);
        },

        nudgeBound(which, delta) {
            this.change(() => {
                this.edit[which] += delta;

                if (which === 'in') {
                    this.edit.in = clamp(this.edit.in, 0, this.edit.out - MIN_REGION);
                } else {
                    this.edit.out = clamp(this.edit.out, this.edit.in + MIN_REGION, config.tilawa.duration);
                }
            });
            this.ensureVisible(this.edit[which]);
        },

        typeBound(which, text) {
            const time = this.parseClock(text);

            if (time !== null) {
                this.setBound(which, time);
                this.ensureVisible(this.edit[which]);
            }
        },

        // ── Pointer work on the timeline ────────────────────────────

        trackDown(event) {
            if (event.button !== 0) {
                return;
            }

            const time = this.timeAt(event.clientX);

            drag = { kind: 'pending', x: event.clientX, time };
            this.listen();
        },

        trackHover(event) {
            if (! drag) {
                this.hoverTime = this.timeAt(event.clientX);
            }
        },

        trackDouble(event) {
            this.selection = null;
            this.play(this.timeAt(event.clientX));
        },

        cutDown(event, index) {
            this.selectedCut = index;
            drag = { kind: 'pending', x: event.clientX, time: this.timeAt(event.clientX) };
            this.listen();
        },

        wordDown(event, id) {
            this.pickedWord = id;
            this.seek(this.words[id].start);
        },

        dragStart(event, kind, index = null) {
            if (event.button !== 0) {
                return;
            }

            this.snapshot();
            drag = { kind, index };

            if (kind === 'word' || kind === 'word-end') {
                this.pickedWord = index;
                drag.joined = this.joinedEdge(index, kind === 'word' ? 'start' : 'end');
            }

            this.listen();
        },

        listen() {
            const move = (event) => this.dragMove(event);
            const up = (event) => {
                window.removeEventListener('pointermove', move);
                window.removeEventListener('pointerup', up);
                this.dragEnd(event);
            };

            window.addEventListener('pointermove', move);
            window.addEventListener('pointerup', up);
        },

        snapTime(time, event) {
            if (! this.snap || event.altKey) {
                return time;
            }

            const reach = SNAP_PX / this.$refs.track.getBoundingClientRect().width * this.span();
            const targets = [this.playhead];

            for (const [from, to] of pauses) {
                if (to >= this.view.start && from <= this.view.end) {
                    targets.push(from, to);
                }
            }

            let best = time;
            let distance = reach;

            for (const target of targets) {
                if (Math.abs(target - time) < distance) {
                    distance = Math.abs(target - time);
                    best = target;
                }
            }

            return best;
        },

        dragMove(event) {
            if (! drag) {
                return;
            }

            const raw = this.timeAt(event.clientX);

            if (drag.kind === 'pending') {
                if (Math.abs(event.clientX - drag.x) > 4) {
                    drag.kind = 'select';
                    this.cutMark = null;
                } else {
                    return;
                }
            }

            if (drag.kind === 'select') {
                this.selection = { from: Math.min(drag.time, raw), to: Math.max(drag.time, raw) };

                return;
            }

            const time = this.snapTime(raw, event);
            const index = drag.index;

            if (drag.kind === 'in') {
                this.edit.in = round3(clamp(time, 0, this.edit.out - MIN_REGION));
            } else if (drag.kind === 'out') {
                this.edit.out = round3(clamp(time, this.edit.in + MIN_REGION, config.tilawa.duration));
            } else if (drag.kind === 'cut-start') {
                this.edit.cuts[index][0] = round3(clamp(time, this.edit.in, this.edit.cuts[index][1] - MIN_CUT));
            } else if (drag.kind === 'cut-end') {
                this.edit.cuts[index][1] = round3(clamp(time, this.edit.cuts[index][0] + MIN_CUT, this.edit.out));
            } else if (drag.kind === 'word' || drag.kind === 'word-end') {
                this.setWordEdge(index, drag.kind === 'word' ? 'start' : 'end', time, drag.joined);
                this.touchWords(false);
            }

            this.requestDraw();
            this.updateStage(true);
        },

        dragEnd(event) {
            const current = drag;

            drag = null;

            if (! current) {
                return;
            }

            if (current.kind === 'pending') {
                this.selection = null;
                this.seek(current.time);

                return;
            }

            if (current.kind === 'select') {
                if (this.selection && this.selection.to - this.selection.from < MIN_CUT) {
                    this.selection = null;
                }

                return;
            }

            this.afterEdit();
        },

        overviewDown(event) {
            const box = this.$refs.overview.getBoundingClientRect();
            const centre = (clientX) => {
                const time = clamp((clientX - box.left) / box.width, 0, 1) * config.tilawa.duration;

                this.setView(time - this.span() / 2, this.span());
            };
            const move = (moveEvent) => centre(moveEvent.clientX);
            const up = () => {
                window.removeEventListener('pointermove', move);
                window.removeEventListener('pointerup', up);
            };

            centre(event.clientX);
            window.addEventListener('pointermove', move);
            window.addEventListener('pointerup', up);
        },

        onWheel(event) {
            const box = this.$refs.track.getBoundingClientRect();

            if (event.ctrlKey || event.metaKey) {
                return this.zoomBy(Math.exp(event.deltaY * 0.0015), this.timeAt(event.clientX));
            }

            const delta = Math.abs(event.deltaX) > Math.abs(event.deltaY) ? event.deltaX : event.deltaY;

            this.setView(this.view.start + delta / box.width * this.span(), this.span());
        },

        // ── Preview stage ───────────────────────────────────────────

        backgroundUrl() {
            return this.backgrounds.find((item) => item.key === this.look.background)?.url ?? '';
        },

        frameStyle() {
            return `width:${frame.width}px;height:${frame.height}px;transform:scale(${this.stageScale})`;
        },

        ayahStyle() {
            const factor = this.look.subtitle.mode === 'single' ? 1.45 : 1;
            const size = config.ayahSize * this.look.subtitle.size / 100 * factor;

            return `top:${this.look.subtitle.y * frame.height}px;font-size:${size * config.emRatio.ayah}px;line-height:${size}px;--se-hl:${this.look.subtitle.color};--se-ease:${easeFor(this.lead())}s`;
        },

        stageDown(event) {
            if (event.button !== 0) {
                return;
            }

            const box = this.$refs.stage.getBoundingClientRect();

            if (this.tab === 'subtitles') {
                const place = (clientY) => {
                    this.look.subtitle.y = Math.round(clamp((clientY - box.top) / box.height, 0.25, 0.85) * 100) / 100;
                };

                place(event.clientY);

                return this.follow((moveEvent) => place(moveEvent.clientY));
            }

            if (this.tab === 'background') {
                const image = this.$refs.frame.querySelector('.se-frame-bg');

                if (! image || ! image.naturalWidth) {
                    return;
                }

                const scale = Math.max(box.width / image.naturalWidth, box.height / image.naturalHeight);
                const overflowX = image.naturalWidth * scale - box.width;
                const overflowY = image.naturalHeight * scale - box.height;
                const start = { x: event.clientX, y: event.clientY, focus: [...this.look.focus] };

                return this.follow((moveEvent) => {
                    this.look.focus = [
                        overflowX > 1 ? Math.round(clamp(start.focus[0] - (moveEvent.clientX - start.x) / overflowX, 0, 1) * 1000) / 1000 : 0.5,
                        overflowY > 1 ? Math.round(clamp(start.focus[1] - (moveEvent.clientY - start.y) / overflowY, 0, 1) * 1000) / 1000 : 0.5,
                    ];
                });
            }

            this.togglePlay();
        },

        follow(onMove) {
            const up = () => {
                window.removeEventListener('pointermove', onMove);
                window.removeEventListener('pointerup', up);
            };

            window.addEventListener('pointermove', onMove);
            window.addEventListener('pointerup', up);
        },

        /**
         * Draw the subtitle line at the current moment of the short, the same
         * way the render's ASS events do.
         */
        updateStage(force = false) {
            const element = this.$refs.ayah;

            if (! element) {
                return;
            }

            const output = this.outputNow();
            const lines = this.captionLines();
            const mode = this.look.subtitle.mode;
            let state = null;

            if (output !== null) {
                for (let index = 0; index < lines.length; index++) {
                    const line = lines[index];

                    if (output >= line.show && output < line.hide) {
                        let k = mode === 'single' ? 0 : -2;

                        for (let i = 0; i < line.words.length; i++) {
                            if (line.lit[i] <= output) {
                                k = i;
                            }
                        }

                        const tail = mode !== 'single' && output >= line.tail;

                        state = { index, k: tail ? -1 : k };
                        break;
                    }
                }
            }

            const key = state ? `${state.index}:${state.k}:${mode}:${linesCache.key}` : 'none';
            const wordId = state && state.k >= 0 ? lines[state.index].words[state.k].id : null;

            this.currentWordId = wordId;
            this.currentLine = state ? state.index : null;
            element.style.opacity = state ? this.stageOpacity(lines[state.index], state.k, output, mode) : '';

            if (! force && key === stageKey) {
                return;
            }

            stageKey = key;
            element.replaceChildren();

            if (! state) {
                return;
            }

            const line = lines[state.index];

            if (mode === 'single') {
                const span = document.createElement('span');

                span.className = 'is-now';
                span.textContent = line.words[state.k].text;
                element.append(span);

                return;
            }

            line.words.forEach((word, i) => {
                const span = document.createElement('span');

                span.textContent = word.text;
                const previous = state.k === -1 ? line.words.length - 1 : state.k - 1;

                span.className = i === previous ? 'is-done is-prev' : (state.k === -1 || i < state.k ? 'is-done' : (i === state.k ? 'is-now' : 'is-next'));
                element.append(span);

                if (i < line.words.length - 1) {
                    element.append(document.createTextNode(' '));
                }
            });
        },

        stageOpacity(line, k, output, mode) {
            if (mode !== 'single') {
                return envelopeOpacity(output, line.show, line.hide, line.fadeIn, line.fadeOut);
            }

            const last = k >= line.words.length - 1;
            const start = k === 0 ? line.show : line.lit[k];
            const end = last ? line.hide : line.lit[k + 1];

            return envelopeOpacity(output, start, end, Math.min(SINGLE_FADE_IN, easeFor(this.lead())), last ? LINE_FADE_OUT : SINGLE_FADE_OUT);
        },

        // ── Words ───────────────────────────────────────────────────

        touchWords(record = true) {
            if (record) {
                this.markDirty();
            }

            this.wordsRev++;
        },

        captionLines() {
            const mode = this.look.subtitle.mode;
            const perLine = Math.max(1, this.look.subtitle.per_line);
            const lead = this.lead();
            const key = `${this.wordsRev}|${this.editKey()}|${perLine}|${mode}|${lead}`;

            if (linesCache.key === key) {
                return linesCache.lines;
            }

            const runs = [];
            let run = [];
            let previousEnd = null;

            this.words.forEach((word, id) => {
                const span = this.outputSpan(word.start, word.end);

                if (! span || ! String(word.text).trim()) {
                    return;
                }

                if (run.length && previousEnd !== null && span[0] - previousEnd > LINE_GAP) {
                    runs.push(run);
                    run = [];
                }

                run.push({ id, text: this.shown(word.text), start: span[0], end: Math.max(span[1], span[0] + 0.05) });
                previousEnd = span[1];

                if (word.br) {
                    runs.push(run);
                    run = [];
                }
            });

            if (run.length) {
                runs.push(run);
            }

            const lines = [];

            for (const words of runs) {
                const parts = Math.ceil(words.length / perLine);
                let from = 0;

                for (let part = 1; part <= parts; part++) {
                    const to = Math.round(part * words.length / parts);

                    if (to > from) {
                        lines.push({ words: words.slice(from, to) });
                    }

                    from = to;
                }
            }

            const length = this.shortLength();
            const hold = mode === 'single' ? HOLD_SINGLE : HOLD;

            const soft = lines.map((line, index) => mode !== 'single' && (index === 0
                || line.words[0].start - lines[index - 1].words[lines[index - 1].words.length - 1].end >= lead + LINE_FADE_IN + LINE_FADE_OUT));
            const showAt = (index) => Math.max(0, lines[index].words[0].start - lead - (soft[index] ? LINE_FADE_IN : 0));
            let previousHide = 0;

            lines.forEach((line, index) => {
                const last = line.words[line.words.length - 1];
                const show = Math.max(showAt(index), previousHide);
                const nextShow = index < lines.length - 1 ? showAt(index + 1) : length;
                const hide = Math.min(length, Math.max(Math.min(length, last.end + hold, nextShow), last.start - lead + LAST_WORD_LIT, show + 0.1));

                line.start = line.words[0].start;
                line.show = show;
                line.hide = hide;
                line.fadeIn = soft[index] ? LINE_FADE_IN : SWAP_FADE;
                line.fadeOut = index < lines.length - 1 && ! soft[index + 1] ? SWAP_FADE : LINE_FADE_OUT;
                line.lit = line.words.map((word) => Math.min(hide, Math.max(show, word.start - lead)));
                line.tail = Math.min(hide, Math.max(last.end, last.start + 0.3, line.lit[line.lit.length - 1] + easeFor(lead)));
                previousHide = hide;
            });

            linesCache = { key, lines };

            return lines;
        },

        wordLines() {
            return this.captionLines().map((line) => ({ ids: line.words.map((word) => word.id), start: line.start }));
        },

        visibleWordCount() {
            return this.captionLines().reduce((sum, line) => sum + line.words.length, 0);
        },

        visibleWordChips() {
            const chips = [];

            this.words.forEach((word, id) => {
                if (word.end < this.view.start || word.start > this.view.end || ! this.inRegion(word.start) && ! this.inRegion(word.end - 0.001)) {
                    return;
                }

                chips.push({ id, start: word.start, end: word.end, cut: this.outputSpan(word.start, word.end) === null });
            });

            return chips.slice(0, 500);
        },

        wordsCover() {
            const covered = this.subtitles.covered;

            return Array.isArray(covered) && covered[0] <= this.edit.in + 0.05 && covered[1] >= this.edit.out - 0.05;
        },

        subtitleBadge() {
            if (this.subtitles.state === 'working' || this.subtitles.state === 'failed') {
                return this.subtitles.state;
            }

            if (! this.words.length) {
                return 'none';
            }

            return this.wordsCover() ? 'ready' : 'warn';
        },

        seekWord(id, playIt = false) {
            const word = this.words[id];

            if (! word) {
                return;
            }

            this.ensureVisible(word.start);
            this.seek(word.start);

            if (playIt && ! this.playing) {
                this.play(word.start);
            }
        },

        shiftWords(delta) {
            const from = this.shiftScope === 'after' && this.picked() ? this.pickedWord : 0;
            const previous = this.words[from - 1];

            this.snapshot();
            this.words.forEach((word, id) => {
                if (id < from) {
                    return;
                }

                word.start = round3(Math.max(previous ? previous.start + 0.05 : 0, word.start + delta));
                word.end = round3(Math.max(word.start + 0.05, word.end + delta));
            });

            if (previous && previous.end > this.words[from].start) {
                previous.end = this.words[from].start;
            }

            this.touchWords();
            this.requestDraw();
            this.updateStage(true);
            this.toast(i18n.shifted.replace(':ms', (delta > 0 ? '+' : '') + Math.round(delta * 1000)));
        },

        removeLine(ids) {
            this.snapshot();

            const remove = new Set(ids);
            const previous = ids[0] - 1;

            if (this.words[previous]) {
                this.words[previous].br = true;
            }

            this.words = this.words.filter((word, id) => ! remove.has(id));
            this.pickedWord = null;
            this.touchWords();
            this.updateStage(true);
            this.toast(i18n.lineRemoved);
        },

        async generateSubtitles() {
            this.pause();
            clearTimeout(saveTimer);

            const result = await wire.generateSubtitles(this.payload());

            this.saveState = 'saved';
            this.subtitles.state = result.state;
            this.subtitles.error = null;

            if (result.state === 'working') {
                this.pollSubtitles();
            }
        },

        pollSubtitles() {
            this.workingSince = this.workingSince ?? Date.now();
            clearInterval(clockTimer);
            clockTimer = setInterval(() => {
                this.now = Date.now();
            }, 1000);

            const poll = async () => {
                const state = await wire.subtitleState();

                if (state.state === 'working') {
                    pollTimer = setTimeout(poll, POLL_DELAY);

                    return;
                }

                clearInterval(clockTimer);
                this.workingSince = null;
                this.subtitles.state = state.state;
                this.subtitles.error = state.error;
                this.subtitles.covered = state.covered;

                if (state.state === 'ready' && Array.isArray(state.words)) {
                    this.snapshot();
                    this.words = state.words.map((word) => ({ ...word }));
                    this.pickedWord = null;
                    this.touchWords(false);
                    this.updateStage(true);
                }
            };

            clearTimeout(pollTimer);
            pollTimer = setTimeout(poll, POLL_DELAY);
        },

        elapsed() {
            if (! this.workingSince) {
                return '';
            }

            return Math.max(0, Math.round((this.now - this.workingSince) / 1000)) + 's';
        },

        // ── Fine timing ─────────────────────────────────────────────

        /**
         * How long before the reciter starts a word it is lit.
         */
        lead() {
            const value = Number(this.look.subtitle.lead);

            return Number.isFinite(value) ? clamp(value, 0, MAX_LEAD) : WORD_LEAD;
        },

        picked() {
            return this.pickedWord !== null ? this.words[this.pickedWord] ?? null : null;
        },

        pickWord(id) {
            if (! this.words[id]) {
                return;
            }

            this.pickedWord = id;
            this.seekWord(id);
        },

        /**
         * The chosen word, or else the word being recited, or the first one.
         */
        ensurePicked() {
            if (this.picked()) {
                return true;
            }

            const order = this.tapOrder();
            const id = this.currentWordId ?? order[0] ?? null;

            if (id === null) {
                return false;
            }

            this.pickedWord = id;

            return true;
        },

        pickStep(direction) {
            const order = this.tapOrder();

            if (! order.length) {
                return;
            }

            const index = order.indexOf(this.pickedWord);
            const next = index < 0 ? (direction > 0 ? 0 : order.length - 1) : clamp(index + direction, 0, order.length - 1);

            this.pickWord(order[next]);
        },

        canStep(direction) {
            const order = this.tapOrder();
            const index = order.indexOf(this.pickedWord);

            return index >= 0 && index + direction >= 0 && index + direction < order.length;
        },

        pickedPosition() {
            const order = this.tapOrder();
            const index = order.indexOf(this.pickedWord);

            return index < 0 ? '' : (index + 1) + ' / ' + order.length;
        },

        pickedLength() {
            const word = this.picked();

            return word ? (word.end - word.start).toFixed(2) + 's' : '';
        },

        /**
         * A word time on the short's own clock, the clock of the preview.
         */
        wordClock(time) {
            if (time === undefined || time === null) {
                return '—';
            }

            const output = this.toOutput(time);

            return output === null ? '—' : this.clock(output, 2);
        },

        /**
         * Whether the word shares an edge with its neighbour, so moving the
         * edge moves the neighbour's too.
         */
        joinedEdge(id, which) {
            const word = this.words[id];
            const neighbour = this.words[which === 'start' ? id - 1 : id + 1];

            if (! word || ! neighbour) {
                return false;
            }

            return which === 'start' ? neighbour.end >= word.start - 0.06 : neighbour.start <= word.end + 0.06;
        },

        /**
         * Move one edge of a word, keeping it at least 50ms long and in
         * order with its neighbours.
         */
        setWordEdge(id, which, time, joined = null) {
            const word = this.words[id];

            if (! word) {
                return;
            }

            const previous = this.words[id - 1];
            const next = this.words[id + 1];
            const linked = joined ?? this.joinedEdge(id, which);

            if (which === 'start') {
                const start = round3(clamp(time, previous ? previous.start + 0.05 : 0, word.end - 0.05));

                word.start = start;

                if (previous && (linked || previous.end > start)) {
                    previous.end = start;
                }

                return;
            }

            const limit = next ? (linked ? next.end - 0.05 : next.start) : config.tilawa.duration;
            const end = round3(clamp(time, word.start + 0.05, Math.max(word.start + 0.05, limit)));

            word.end = end;

            if (next && linked) {
                next.start = end;
            }
        },

        wordsChanged() {
            this.touchWords();
            this.requestDraw();
            this.updateStage(true);
            this.fitScope();
        },

        editWord(which, time) {
            if (! this.ensurePicked()) {
                return this.toast(i18n.pickFirst, 'error');
            }

            this.snapshot();
            this.setWordEdge(this.pickedWord, which, time);
            this.wordsChanged();
        },

        // ── Word scope: the chosen word up close ───────────────────

        scopeSpan() {
            return Math.max(0.001, this.scope.end - this.scope.start);
        },

        scopePct(time) {
            return (time - this.scope.start) / this.scopeSpan() * 100;
        },

        scopeStyle(from, to) {
            const a = Math.max(from, this.scope.start - 1);
            const b = Math.min(to, this.scope.end + 1);

            if (b <= a) {
                return 'display:none';
            }

            return `left:${this.scopePct(a)}%;width:${(b - a) / this.scopeSpan() * 100}%`;
        },

        scopeTimeAt(clientX) {
            const box = this.$refs.scope.getBoundingClientRect();

            return this.scope.start + clamp((clientX - box.left) / box.width, 0, 1) * this.scopeSpan();
        },

        /**
         * Frame the chosen word with a second or so either side, and keep
         * the frame still while the word stays well inside it.
         */
        fitScope(force = false) {
            const word = this.picked();

            if (! word) {
                return;
            }

            const { start, end } = this.scope;

            if (! force && word.start >= start + 0.25 && word.end <= end - 0.25) {
                return;
            }

            const total = config.tilawa.duration;
            const length = word.end - word.start;
            const span = Math.min(total, Math.max(SCOPE_MIN, length + SCOPE_PAD * 2));
            const from = clamp(word.start - (span - length) / 2, 0, Math.max(0, total - span));

            this.scope = { start: from, end: from + span };
        },

        scopeWheel(event) {
            const span = this.scopeSpan();
            const total = config.tilawa.duration;
            let next = span;
            let start;

            const sideways = Math.abs(event.deltaX) > Math.abs(event.deltaY);

            if (event.ctrlKey || event.metaKey) {
                const anchor = this.scopeTimeAt(event.clientX);

                next = clamp(span * Math.exp(event.deltaY * 0.0015), 1, Math.min(30, total));
                start = anchor - (anchor - this.scope.start) * (next / span);
            } else if (sideways || event.shiftKey) {
                const delta = sideways ? event.deltaX : event.deltaY;

                start = this.scope.start + delta / this.$refs.scope.getBoundingClientRect().width * span;
            } else {
                return;
            }

            event.preventDefault();

            start = clamp(start, 0, Math.max(0, total - next));
            this.scope = { start, end: start + next };
        },

        /**
         * The neighbours of the chosen word inside the frame.
         */
        scopeChips() {
            const { start, end } = this.scope;
            const ids = [];

            this.words.forEach((word, id) => {
                if (id !== this.pickedWord && word.end > start && word.start < end && String(word.text).trim()) {
                    ids.push(id);
                }
            });

            return ids;
        },

        scopeHoverAt(event) {
            if (! gesture) {
                this.scopeHover = this.scopeTimeAt(event.clientX);
            }
        },

        scopeLeave() {
            if (! gesture) {
                this.scopeHover = null;
            }
        },

        scopeSnap(time, event) {
            if (! this.snap || event.altKey) {
                return time;
            }

            const reach = SNAP_PX / this.$refs.scope.getBoundingClientRect().width * this.scopeSpan();
            const targets = [this.playhead];

            for (const [from, to] of pauses) {
                if (to >= this.scope.start && from <= this.scope.end) {
                    targets.push(from, to);
                }
            }

            if (gesture?.previous) {
                targets.push(gesture.previous.end);
            }

            if (gesture?.next) {
                targets.push(gesture.next.start);
            }

            let best = time;
            let distance = reach;

            for (const target of targets) {
                if (Math.abs(target - time) < distance) {
                    distance = Math.abs(target - time);
                    best = target;
                }
            }

            return best;
        },

        /**
         * Press on the frame: drag across the wave to draw the word over its
         * sound, drag an edge or the word itself, or click before or after
         * the word to bring its nearest edge there.
         */
        scopeDown(event, kind = 'draw') {
            const id = this.pickedWord;
            const word = this.picked();

            if (event.button !== 0 || ! word) {
                return;
            }

            event.preventDefault();

            const previous = this.words[id - 1];
            const next = this.words[id + 1];

            gesture = {
                kind,
                id,
                x: event.clientX,
                moved: false,
                word: { start: word.start, end: word.end },
                previous: previous ? { start: previous.start, end: previous.end } : null,
                next: next ? { start: next.start, end: next.end } : null,
                joinStart: kind !== 'draw' && this.joinedEdge(id, 'start'),
                joinEnd: kind !== 'draw' && this.joinedEdge(id, 'end'),
            };
            gesture.raw = this.scopeTimeAt(event.clientX);
            gesture.time = this.scopeSnap(gesture.raw, event);

            const move = (moveEvent) => this.scopeMove(moveEvent);
            const up = (upEvent) => {
                window.removeEventListener('pointermove', move);
                window.removeEventListener('pointerup', up);
                window.removeEventListener('pointercancel', up);
                this.scopeUp(upEvent);
            };

            window.addEventListener('pointermove', move);
            window.addEventListener('pointerup', up);
            window.addEventListener('pointercancel', up);
        },

        scopeMove(event) {
            if (! gesture) {
                return;
            }

            const raw = this.scopeTimeAt(event.clientX);

            this.scopeHover = raw;

            if (! gesture.moved) {
                if (Math.abs(event.clientX - gesture.x) <= 3) {
                    return;
                }

                gesture.moved = true;
                this.snapshot();
                this.pause();
            }

            const time = this.scopeSnap(raw, event);
            const { word } = gesture;

            if (gesture.kind === 'draw') {
                this.placeWord(Math.min(gesture.time, time), Math.max(gesture.time, time));
            } else if (gesture.kind === 'start') {
                this.placeWord(time, word.end);
            } else if (gesture.kind === 'end') {
                this.placeWord(word.start, time);
            } else {
                this.placeWord(word.start + raw - gesture.raw, word.end + raw - gesture.raw, true);
            }

            this.touchWords(false);
            this.updateStage(true);
        },

        scopeUp() {
            const current = gesture;

            gesture = null;
            this.scopeHover = null;

            if (! current) {
                return;
            }

            if (current.moved) {
                return this.scopeDone();
            }

            const word = this.words[current.id];

            if (current.kind === 'draw' && word && (current.time < word.start || current.time > word.end)) {
                gesture = current;
                this.snapshot();

                if (current.time < word.start) {
                    this.placeWord(current.time, word.end);
                } else {
                    this.placeWord(word.start, current.time);
                }

                gesture = null;

                return this.scopeDone();
            }

            this.seek(current.time);
        },

        scopeDone() {
            this.wordsChanged();
            this.hearWord();
        },

        /**
         * Put the chosen word at a span, measured from where the gesture
         * began: neighbours joined to it follow its edges, neighbours it now
         * runs into give way, and every word keeps at least 50ms.
         */
        placeWord(start, end, keepLength = false) {
            const word = this.words[gesture.id];
            const previous = this.words[gesture.id - 1];
            const next = this.words[gesture.id + 1];
            const low = gesture.previous ? gesture.previous.start + MIN_WORD : 0;
            const high = gesture.next ? gesture.next.end - MIN_WORD : config.tilawa.duration;

            if (keepLength) {
                const length = Math.min(end - start, high - low);

                start = clamp(start, low, high - length);
                end = start + length;
            }

            start = clamp(start, low, high - MIN_WORD);
            end = clamp(end, start + MIN_WORD, high);
            word.start = round3(start);
            word.end = round3(end);

            if (previous) {
                previous.end = gesture.joinStart || gesture.previous.end > word.start ? word.start : gesture.previous.end;
            }

            if (next) {
                next.start = gesture.joinEnd || gesture.next.start < word.end ? word.end : gesture.next.start;
            }
        },

        drawScope() {
            const canvas = this.$refs.scopeCanvas;

            if (! canvas || canvas.width < 2 || this.tab !== 'timing') {
                return;
            }

            const context = canvas.getContext('2d');
            const dpr = window.devicePixelRatio || 1;
            const width = canvas.width;
            const height = canvas.height;
            const top = SCOPE_LANE * dpr;
            const ruler = SCOPE_RULER * dpr;
            const { start, end } = this.scope;
            const span = end - start;
            const word = this.picked();
            const middle = top + (height - ruler - top) / 2;
            const reach = (height - ruler - top) / 2 - 6 * dpr;

            context.clearRect(0, 0, width, height);
            context.fillStyle = 'rgba(255,255,255,.035)';
            context.fillRect(0, 0, width, top);
            context.fillRect(0, height - ruler, width, ruler);

            if (peaks) {
                const step = width / (span * PEAK_RATE);
                const bar = Math.max(1, step * 0.6);
                const first = Math.max(0, Math.floor(start * PEAK_RATE));
                const last = Math.min(peaks.length - 1, Math.ceil(end * PEAK_RATE));

                for (let i = first; i <= last; i++) {
                    const time = i / PEAK_RATE;
                    const x = (time - start) / span * width;
                    const half = Math.max(dpr, peaks[i] / 255 * reach);
                    const inside = this.inRegion(time);

                    if (inside && this.cutAt(time)) {
                        context.fillStyle = 'rgba(239,68,68,.5)';
                    } else if (word && time >= word.start && time < word.end) {
                        context.fillStyle = '#e9c46a';
                    } else {
                        context.fillStyle = inside ? 'rgba(255,255,255,.34)' : 'rgba(255,255,255,.14)';
                    }

                    context.fillRect(Math.round(x - bar / 2), middle - half, bar, half * 2);
                }
            }

            const every = span <= 8 ? 1 : (span <= 20 ? 5 : 10);
            const major = every === 1 ? 5 : every * 2;
            const tickTop = height - ruler;
            let offset = 0;

            context.font = `${10 * dpr}px system-ui, sans-serif`;
            context.textBaseline = 'middle';
            context.lineWidth = 1;

            for (const [from, to] of this.segments()) {
                const a = Math.max(from, start);
                const b = Math.min(to, end);

                if (b > a) {
                    const last = (offset + b - from) * 10;

                    for (let n = Math.ceil((offset + a - from) * 10 / every) * every; n <= last; n += every) {
                        const x = Math.round((from + n / 10 - offset - start) / span * width) + 0.5;
                        const big = n % major === 0;

                        context.strokeStyle = big ? 'rgba(255,255,255,.35)' : 'rgba(255,255,255,.14)';
                        context.beginPath();
                        context.moveTo(x, tickTop);
                        context.lineTo(x, tickTop + (big ? 6 : 3) * dpr);
                        context.stroke();

                        if (big) {
                            context.fillStyle = 'rgba(255,255,255,.5)';
                            context.fillText(this.clock(n / 10, 1), x + 3 * dpr, tickTop + ruler * 0.62);
                        }
                    }
                }

                offset += to - from;
            }
        },

        wordAtPlayhead(which) {
            this.editWord(which, this.playhead);
        },

        hearWord(id = null) {
            if (id !== null) {
                this.pickedWord = id;
            }

            if (! this.ensurePicked()) {
                return;
            }

            const word = this.picked();

            this.ensureVisible(word.start);
            this.startSource(Math.max(0, word.start - 0.25), Math.min(config.tilawa.duration, word.end + 0.15));
        },

        toggleBreak() {
            if (! this.ensurePicked()) {
                return this.toast(i18n.pickFirst, 'error');
            }

            const word = this.picked();

            this.snapshot();
            word.br = ! word.br;
            this.wordsChanged();
            this.toast(word.br ? i18n.lineBreakOn : i18n.lineBreakOff);
        },

        setRate(speed) {
            this.rate = speed;
            srcAudio.playbackRate = speed;
            shortAudio.playbackRate = speed;
        },

        async fitWords() {
            if (this.fitting || ! this.words.length) {
                return;
            }

            this.fitting = true;

            try {
                const result = await wire.fitWords(this.payload());

                if (! result.moved) {
                    return this.toast(i18n.fittedNone);
                }

                this.snapshot();
                this.words = result.words.map((word) => ({ ...word }));

                if (this.pickedWord !== null && ! this.words[this.pickedWord]) {
                    this.pickedWord = null;
                }

                this.wordsChanged();
                this.toast(i18n.fitted.replace(':count', result.moved));
            } catch (error) {
                this.toast(i18n.fitFailed, 'error');
            } finally {
                this.fitting = false;
            }
        },

        // ── Tap timing ──────────────────────────────────────────────

        tapOrder() {
            return this.captionLines().flatMap((line) => line.words.map((word) => word.id));
        },

        startTap() {
            const order = this.tapOrder();

            if (! order.length) {
                return;
            }

            const fromLine = this.currentLine !== null ? this.captionLines()[this.currentLine]?.words[0].id : null;
            const from = this.pickedWord !== null && order.includes(this.pickedWord) ? this.pickedWord : fromLine;

            this.snapshot();
            this.tap = { on: true, index: from ?? order[0] };
            this.pickedWord = this.tap.index;
            this.startSource(Math.max(this.edit.in, this.words[this.tap.index].start - 1.2), this.edit.out);
        },

        tapNow() {
            const order = this.tapOrder();
            const id = this.tap.index;
            const word = this.words[id];

            if (! word) {
                return this.stopTap();
            }

            const time = round3(this.playhead);
            const previous = this.words[id - 1];

            word.start = time;

            if (previous && previous.end > time - 0.6) {
                previous.end = time;
            }

            if (word.end < time + 0.1) {
                word.end = time + 0.3;
            }

            this.touchWords(false);

            const next = order[order.indexOf(id) + 1];

            if (next === undefined) {
                this.stopTap();
                this.toast(i18n.tapDone);

                return;
            }

            this.tap.index = next;
            this.pickedWord = next;
        },

        stopTap() {
            this.tap = { on: false, index: 0 };
            this.pause();

            for (let i = 1; i < this.words.length; i++) {
                if (this.words[i].start < this.words[i - 1].start + 0.05) {
                    this.words[i].start = round3(this.words[i - 1].start + 0.05);
                }
            }

            this.words.forEach((word) => {
                word.end = Math.max(word.end, word.start + 0.05);
            });

            this.touchWords();
            this.updateStage(true);
        },

        tapWord() {
            return this.shown(this.words[this.tap.index]?.text ?? '');
        },

        /**
         * A word as the render draws it: an ayah closes with its number in
         * ornate brackets.
         */
        shown(text) {
            return String(text ?? '').trim().replace(/۝\s*([٠-٩]+)/g, '﴿$1﴾');
        },

        // ── Backgrounds ─────────────────────────────────────────────

        pickBackground(key) {
            this.look.background = key;
        },

        addBackground(item) {
            if (! item) {
                return;
            }

            const libraryCount = this.backgrounds.filter((one) => one.kind === 'library').length;

            this.backgrounds.splice(libraryCount, 0, item);
            this.look.background = item.key;
        },

        askRemoveBackground(key) {
            this.removingBackground = key;
        },

        async removeBackground() {
            const key = this.removingBackground;

            this.removingBackground = null;

            if (key && await wire.removeBackground(key)) {
                this.backgrounds = this.backgrounds.filter((item) => item.key !== key);

                if (this.look.background === key) {
                    this.look.background = this.backgrounds[0]?.key ?? null;
                }
            }
        },

        // ── Keyboard ────────────────────────────────────────────────

        onKey(event) {
            const target = event.target;
            const typing = target && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)) && target.type !== 'checkbox' && target.type !== 'range';

            if (this.confirmDiscard || this.removingBackground || this.shortcutsOpen || typing) {
                return;
            }

            const code = event.code;
            const mod = event.ctrlKey || event.metaKey;
            const handled = () => event.preventDefault();

            if (mod && code === 'KeyZ') {
                handled();

                return event.shiftKey ? this.redo() : this.undo();
            }

            if (mod && code === 'KeyY') {
                handled();

                return this.redo();
            }

            if (mod || event.altKey && ! ['ArrowLeft', 'ArrowRight'].includes(code)) {
                return;
            }

            switch (code) {
                case 'Space':
                    handled();

                    return this.togglePlay();
                case 'Enter':
                case 'NumpadEnter':
                    if (target && target.tagName === 'BUTTON') {
                        return;
                    }

                    handled();

                    return this.playShort();
                case 'KeyI':
                    handled();

                    return this.setBound('in', this.playhead);
                case 'KeyO':
                    handled();

                    return this.setBound('out', this.playhead);
                case 'KeyX':
                    handled();

                    return this.cutKey();
                case 'KeyS':
                    handled();

                    return this.keepSelection();
                case 'KeyP':
                    handled();

                    return this.selection ? this.playSelection() : this.togglePlay();
                case 'KeyT':
                    handled();

                    if (this.tap.on) {
                        return this.tapNow();
                    }

                    this.tab = 'timing';

                    return this.startTap();
                case 'Comma':
                case 'Period':
                    if (! this.words.length) {
                        return;
                    }

                    handled();
                    this.tab = 'timing';

                    return this.pickStep(code === 'Period' ? 1 : -1);
                case 'BracketLeft':
                case 'BracketRight':
                    if (! this.words.length) {
                        return;
                    }

                    handled();
                    this.tab = 'timing';

                    return this.wordAtPlayhead(code === 'BracketLeft' ? 'start' : 'end');
                case 'KeyW':
                    if (! this.words.length) {
                        return;
                    }

                    handled();
                    this.tab = 'timing';

                    return this.hearWord();
                case 'KeyB':
                    if (! this.words.length) {
                        return;
                    }

                    handled();
                    this.tab = 'timing';

                    return this.toggleBreak();
                case 'KeyF':
                    handled();

                    return event.shiftKey ? this.fitAll() : this.fitRegion();
                case 'Equal':
                case 'NumpadAdd':
                    handled();

                    return this.zoomBy(1 / 1.6);
                case 'Minus':
                case 'NumpadSubtract':
                    handled();

                    return this.zoomBy(1.6);
                case 'ArrowLeft':
                case 'ArrowRight': {
                    handled();
                    const step = event.shiftKey ? 1 : (event.altKey ? 1 / 30 : 0.1);

                    return this.seek(this.playhead + (code === 'ArrowRight' ? step : -step));
                }
                case 'Home':
                    handled();

                    return this.seek(this.edit.in);
                case 'End':
                    handled();

                    return this.seek(this.edit.out);
                case 'Delete':
                case 'Backspace':
                    if (this.selectedCut !== null) {
                        handled();

                        return this.removeCut(this.selectedCut);
                    }

                    return;
                case 'Escape':
                    if (this.tap.on) {
                        return this.stopTap();
                    }

                    this.selection = null;
                    this.cutMark = null;
                    this.selectedCut = null;

                    return;
                case 'Slash':
                    if (event.shiftKey) {
                        handled();
                        this.shortcutsOpen = true;
                    }

                    return;
            }
        },

        // ── Helpers ─────────────────────────────────────────────────

        clock(seconds, decimals = 1) {
            let value = Number(seconds) || 0;
            const negative = value < 0;

            value = Math.abs(value);

            const factor = 10 ** decimals;
            const total = Math.round(value * factor) / factor;
            const hours = Math.floor(total / 3600);
            const minutes = Math.floor((total % 3600) / 60);
            const rest = total - hours * 3600 - minutes * 60;
            const secondsText = rest.toFixed(decimals).padStart(decimals ? 3 + decimals : 2, '0');

            return (negative ? '-' : '') + (hours ? hours + ':' + String(minutes).padStart(2, '0') : minutes) + ':' + secondsText;
        },

        parseClock(text) {
            const clean = String(text).replace(/[٠-٩٫،]/g, (char) => INDIC[char]).replace(',', '.').trim();

            if (! /^[\d:.]+$/.test(clean)) {
                return null;
            }

            const parts = clean.split(':').map(Number);

            if (parts.some((part) => Number.isNaN(part))) {
                return null;
            }

            return parts.reduce((sum, part) => sum * 60 + part, 0);
        },

        toast(message, tone = 'success') {
            window.dispatchEvent(new CustomEvent('admin-toast', { detail: { message, tone } }));
        },
    };
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('shortEditor', shortEditor);
});
