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
const MIN_ROOM = 20;
const PICK_GAP = 0.5;
const MIN_CUT = 0.05;
const MIN_WORD = 0.05;
const WORD_ROOM = 0.2;
const WORD_JOIN = 0.6;
const HEAR_BEFORE = 0.8;
const MAX_DRIFT = 3;
const TAPE_SCALE = 150;
const TAPE_BAR = 0.02;
const TAPE_LANE = 44;
const TAPE_RULER = 20;

const INDIC = { '٠': '0', '١': '1', '٢': '2', '٣': '3', '٤': '4', '٥': '5', '٦': '6', '٧': '7', '٨': '8', '٩': '9', '٫': '.', '،': ',' };

const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

const round3 = (value) => Math.round(value * 1000) / 1000;

const copyCut = (cut) => ({ in: cut.in, out: cut.out, cuts: (cut.cuts || []).map(([from, to]) => [from, to]) });

const cutId = (cut) => JSON.stringify([round3(cut.in), round3(cut.out), cut.cuts.map(([from, to]) => [round3(from), round3(to)])]);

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
    let sequence = null;
    let tapeAt = 0;
    let tapeId = 0;
    let tapeHeld = false;
    let spareCut = null;
    let proposedKey = null;

    return {
        config,
        i18n,
        edit: copyCut(config.edit),
        picks: config.picks.map(copyCut),
        pickAt: config.pickAt,
        look: JSON.parse(JSON.stringify(config.look)),
        words: (config.words || []).map((word) => ({ ...word })),
        wordsRev: 0,
        subtitles: { state: config.subtitles.state, error: config.subtitles.error, covered: config.subtitles.covered, theme: config.subtitles.theme },
        backgrounds: config.backgrounds,
        backgroundTheme: null,
        tab: config.tab,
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
        pickedWord: null,
        rate: 1,
        moreTiming: false,
        fitting: false,
        making: false,
        stepping: false,
        confirmLeftover: false,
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

            this.backgroundTheme = this.startingTheme();
            this.normalizeEdit();
            proposedKey = this.picks.length ? cutId(this.freshCut()) : null;
            this.fitRegion(false);
            this.aimNearest();
            this.schedulePreview(0);

            if (this.tab === 'audio') {
                this.openRecitation();
            }

            observer = new ResizeObserver(() => this.resize());
            observer.observe(this.$refs.track);
            observer.observe(this.$refs.overview);
            observer.observe(this.$refs.stage);
            observer.observe(this.$refs.tape);

            this.$watch('look', () => {
                this.markDirty();
                this.updateStage(true);
            });
            this.$watch('view', () => this.requestDraw());
            this.$watch('wordsRev', () => this.requestDraw());
            this.$watch('tab', (tab) => {
                if (tab === 'audio') {
                    this.openRecitation();
                } else {
                    this.stayInShort();
                }

                if (tab === 'timing') {
                    this.aimNearest();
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

            const tapeBox = this.$refs.tape.getBoundingClientRect();

            if (tapeBox.width > 0) {
                const canvas = this.$refs.tapeCanvas;

                canvas.width = Math.round(tapeBox.width * dpr);
                canvas.height = Math.round(tapeBox.height * dpr);
                canvas.style.width = tapeBox.width + 'px';
                canvas.style.height = tapeBox.height + 'px';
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
            return cutId(this.edit);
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

        // ── Shorts picked from the recitation ───────────────────────

        /**
         * Several shorts are chosen in one go: each is confirmed in turn and
         * the timeline moves on to a stretch for the next. `edit` is always
         * the stretch on the timeline, `pickAt` the confirmed short it is, or
         * null while it is still being chosen.
         */
        picking() {
            return config.multi;
        },

        pickNow(index) {
            return index === this.pickAt ? this.edit : this.picks[index];
        },

        pickLength(index) {
            const cut = this.pickNow(index);

            return cut.cuts.reduce((length, [from, to]) => length - (to - from), cut.out - cut.in);
        },

        pickFits(index) {
            const length = this.pickLength(index);

            return length >= config.minLength && length <= config.maxLength + 0.01;
        },

        otherPicks() {
            return this.picks.map((pick, index) => ({ ...pick, index })).filter((pick) => pick.index !== this.pickAt);
        },

        numbered(text, number) {
            return text.replace(':n', number);
        },

        /**
         * A free stretch for the next short: right after the last one picked,
         * else the first gap with room for it.
         */
        freshCut() {
            const total = config.tilawa.duration;
            const last = this.picks[this.picks.length - 1];
            const taken = [...this.picks].sort((a, b) => a.in - b.in);
            const starts = [...(last ? [last.out + PICK_GAP] : []), 0, ...taken.map((pick) => pick.out + PICK_GAP)];

            for (const start of starts) {
                if (taken.some((pick) => start >= pick.in && start < pick.out)) {
                    continue;
                }

                const next = taken.find((pick) => pick.in >= start);
                const room = (next ? next.in - PICK_GAP : total) - start;

                if (room >= MIN_ROOM) {
                    return { in: round3(start), out: round3(start + Math.min(config.firstCut, room)), cuts: [] };
                }
            }

            return { in: 0, out: round3(Math.min(config.firstCut, total)), cuts: [] };
        },

        showStretch() {
            this.selection = null;
            this.selectedCut = null;
            this.cutMark = null;
            this.seek(this.edit.in);
            this.fitRegion(false);
        },

        /**
         * This stretch is a short; go on to the next one.
         */
        confirmPick() {
            if (! this.picking() || this.pickAt !== null || this.picks.length >= config.maxPicks) {
                return;
            }

            if (this.lengthState() !== 'ok') {
                return this.toast(i18n.lengthRange, 'error');
            }

            this.pause();
            this.change(() => {
                this.picks.push(copyCut(this.edit));
                this.edit = this.freshCut();
            });
            proposedKey = this.editKey();
            this.showStretch();
        },

        /**
         * Put a confirmed short back on the timeline to change it.
         */
        openPick(index) {
            this.pause();

            if (index !== this.pickAt) {
                if (this.pickAt === null) {
                    spareCut = copyCut(this.edit);
                }

                this.edit = copyCut(this.picks[index]);
                this.pickAt = index;
                this.afterEdit();
            }

            this.showStretch();
        },

        /**
         * Leave the confirmed short as it is now and choose another.
         */
        pickAnother() {
            if (this.pickAt === null) {
                return;
            }

            this.pause();
            this.pickAt = null;
            this.proposeCut();
            this.afterEdit();
            this.showStretch();
        },

        proposeCut() {
            if (spareCut) {
                this.edit = spareCut;
                spareCut = null;

                return;
            }

            this.edit = this.freshCut();
            proposedKey = this.editKey();
        },

        removePick(index) {
            const open = index === this.pickAt;

            this.pause();
            this.change(() => {
                this.picks.splice(index, 1);

                if (open) {
                    this.pickAt = null;

                    if (this.picks.length) {
                        this.proposeCut();
                    }
                } else if (this.pickAt !== null && this.pickAt > index) {
                    this.pickAt--;
                }
            });

            if (open) {
                this.showStretch();
            }

            this.toast(i18n.shortRemoved);
        },

        /**
         * A stretch chosen for another short but never confirmed.
         */
        leftover() {
            const cut = this.pickAt === null ? this.edit : spareCut;

            return this.picks.length && cut && cutId(cut) !== proposedKey ? cut : null;
        },

        openTab(tab) {
            if (tab !== 'audio' && this.picks.length) {
                return this.nextStep();
            }

            this.tab = tab;
        },

        nextStep() {
            if (! this.picks.length) {
                this.tab = 'background';

                return;
            }

            if (this.leftover() && this.picks.length < config.maxPicks) {
                this.pause();
                this.confirmLeftover = true;

                return;
            }

            this.editPicks();
        },

        /**
         * Every short picked becomes a draft of its own and the first opens.
         */
        async editPicks(withLeftover = false) {
            if (this.stepping) {
                return;
            }

            const payload = this.payload();

            if (withLeftover) {
                payload.picks.push(copyCut(this.leftover()));
            }

            this.confirmLeftover = false;
            this.pause();
            this.stepping = true;
            clearTimeout(saveTimer);

            let moved = false;

            try {
                moved = await wire.editPicks(payload);
            } finally {
                if (! moved) {
                    this.stepping = false;
                    this.markDirty();
                }
            }
        },

        // ── History ─────────────────────────────────────────────────

        stateNow() {
            return JSON.stringify({ edit: this.edit, picks: this.picks, pickAt: this.pickAt, words: this.words, picked: this.pickedWord });
        },

        snapshot() {
            this.history.push(this.stateNow());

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
            sequence = null;
            this.normalizeEdit();

            if (this.pickAt !== null) {
                this.picks[this.pickAt] = copyCut(this.edit);
            }

            this.touchWords(false);
            this.markDirty();
            this.schedulePreview();
            this.requestDraw();
            this.updateStage(true);
        },

        restore(state) {
            const parsed = JSON.parse(state);

            this.edit = parsed.edit;
            this.picks = parsed.picks;
            this.pickAt = parsed.pickAt;
            this.words = parsed.words;
            this.pickedWord = this.words[parsed.picked] ? parsed.picked : null;
            this.selectedCut = null;
            this.selection = null;
            this.afterEdit();
        },

        undo() {
            if (! this.history.length) {
                return this.toast(i18n.nothingToUndo, 'error');
            }

            this.future.push(this.stateNow());
            this.restore(this.history.pop());
            this.toast(i18n.undone);
        },

        redo() {
            if (! this.future.length) {
                return this.toast(i18n.nothingToRedo, 'error');
            }

            this.history.push(this.stateNow());
            this.restore(this.future.pop());
            this.toast(i18n.redone);
        },

        // ── Saving ──────────────────────────────────────────────────

        payload() {
            const payload = {
                edit: { in: this.edit.in, out: this.edit.out, cuts: this.edit.cuts },
                picks: this.picks,
                pickAt: this.pickAt,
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

            if (this.stepping) {
                return;
            }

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

        /**
         * One preview is made at a time; when the cut changed meanwhile, only
         * the newest one is made next.
         */
        async loadPreview(key) {
            if (this.shortLength() <= 0 || loadingKey !== null) {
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
                loadingKey = null;
                this.previewLoading = false;

                if (key !== this.editKey()) {
                    this.schedulePreview(0);
                } else if (this.waiting) {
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
                this.followWords();
                this.updateHeads();
                this.updateStage();

                requestAnimationFrame(tick);
            };

            requestAnimationFrame(tick);
        },

        /**
         * Move the playhead. A small correction keeps aiming at the same
         * word; a jump aims at the word that starts nearest to it.
         */
        seek(time, keepAim = false) {
            this.playhead = clamp(time, 0, config.tilawa.duration);

            if (! keepAim) {
                sequence = null;
                this.aimNearest();
            }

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
        seekOutput(output, keepAim = false) {
            const length = this.shortLength();

            this.seek(output >= length - 0.01 ? this.edit.out : this.toSource(clamp(output, 0, length)), keepAim);
        },

        /**
         * Stop and move by a hair, to put the line right where a word starts.
         */
        nudge(delta) {
            this.pause();
            this.seekOutput((this.outputNow() ?? 0) + delta, true);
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

            this.moveTape();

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

                this.paintTape();
            });
        },

        colorAt(time, others) {
            if (time < this.edit.in || time > this.edit.out) {
                return others.some((pick) => time >= pick.in && time <= pick.out) ? 3 : 0;
            }

            return this.cutAt(time) ? 2 : 1;
        },

        drawColumns(canvas, start, end, top) {
            const context = canvas.getContext('2d');
            const width = canvas.width;
            const height = canvas.height;
            const middle = top + (height - top) / 2;
            const reach = (height - top) / 2 - 2;
            const palette = ['rgba(255,255,255,.2)', '#e9c46a', 'rgba(239,68,68,.55)', '#1db954'];
            const others = this.otherPicks();
            const span = end - start;

            context.clearRect(0, 0, width, height);

            if (! peaks) {
                return context;
            }

            const runs = palette.map(() => []);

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

                runs[this.colorAt((t0 + t1) / 2, others)].push([x, middle - half, half * 2]);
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

        /**
         * A start set past the end, or too close to it, takes the whole
         * short along: it keeps its length and runs on from there.
         */
        setBound(which, time) {
            this.change(() => {
                if (which === 'in') {
                    if (this.edit.out - time < config.minLength) {
                        const length = this.shortLength();

                        this.edit.out = Math.min(time + (length < config.minLength ? config.firstCut : length), config.tilawa.duration);
                    }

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

        dragStart(event, kind, index = null) {
            if (event.button !== 0) {
                return;
            }

            this.snapshot();
            drag = { kind, index };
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

        follow(onMove, onEnd = null) {
            const up = (event) => {
                window.removeEventListener('pointermove', onMove);
                window.removeEventListener('pointerup', up);
                window.removeEventListener('pointercancel', up);
                onEnd?.(event);
            };

            window.addEventListener('pointermove', onMove);
            window.addEventListener('pointerup', up);
            window.addEventListener('pointercancel', up);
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

        shiftWords(delta) {
            this.snapshot();
            this.words.forEach((word) => {
                word.start = round3(Math.max(0, word.start + delta));
                word.end = round3(Math.max(word.start + MIN_WORD, word.end + delta));
            });
            this.wordsChanged();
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
                this.subtitles.theme = state.theme;

                if (state.state === 'ready') {
                    this.followTheme(state.background);
                }

                if (state.state === 'ready' && Array.isArray(state.words)) {
                    this.snapshot();
                    this.words = state.words.map((word) => ({ ...word }));
                    this.pickedWord = null;
                    this.touchWords(false);
                    this.updateStage(true);
                    this.aimNearest();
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

        // ── Timing by pausing ───────────────────────────────────────

        /**
         * How long before the reciter starts a word it is lit.
         */
        lead() {
            const value = Number(this.look.subtitle.lead);

            return Number.isFinite(value) ? clamp(value, 0, MAX_LEAD) : WORD_LEAD;
        },

        /**
         * The words of the short in the order they are heard.
         */
        wordOrder() {
            return this.captionLines().flatMap((line) => line.words.map((word) => word.id));
        },

        picked() {
            return this.pickedWord !== null ? this.words[this.pickedWord] ?? null : null;
        },

        /**
         * When a word starts on the short's own clock.
         */
        wordOutput(id) {
            const word = this.words[id];

            return word ? this.outputSpan(word.start, word.end)?.[0] ?? 0 : 0;
        },

        /**
         * Aim at the word that starts nearest to the playhead.
         */
        aimNearest() {
            const output = this.outputNow() ?? 0;
            let nearest = null;
            let distance = Infinity;

            for (const id of this.wordOrder()) {
                const away = Math.abs(this.wordOutput(id) - output);

                if (away < distance) {
                    distance = away;
                    nearest = id;
                }
            }

            this.pickedWord = nearest;
        },

        ensurePicked() {
            if (this.pickedWord === null || ! this.wordOrder().includes(this.pickedWord)) {
                this.aimNearest();
            }

            return this.pickedWord !== null;
        },

        /**
         * Where a word is expected while words are being set one after the
         * other: its old place, off by as much as the last word was.
         */
        expectedAt(id) {
            return sequence ? (sequence.starts.get(id) ?? 0) + sequence.drift : this.wordOutput(id);
        },

        /**
         * As the short plays, aim at the word being started: once the next
         * one is closer, the current one was fine as it is.
         */
        followWords() {
            if (this.tab !== 'timing' || ! this.playing || ! this.words.length) {
                return;
            }

            const output = this.outputNow() ?? 0;
            const order = this.wordOrder();
            let index = Math.max(0, order.indexOf(this.pickedWord));

            while (index < order.length - 1 && output > (this.expectedAt(order[index]) + this.expectedAt(order[index + 1])) / 2) {
                index++;
            }

            if (order.length && order[index] !== this.pickedWord) {
                this.pickedWord = order[index];
            }
        },

        /**
         * The aimed word between the two before it and the two after it.
         */
        aimWords() {
            const order = this.wordOrder();
            const index = order.indexOf(this.pickedWord);

            return [-2, -1, 0, 1, 2].map((offset) => (index < 0 ? null : order[index + offset] ?? null));
        },

        aim(id) {
            if (id !== null && this.words[id]) {
                this.pickedWord = id;
            }
        },

        aimStep(direction) {
            const order = this.wordOrder();
            const index = order.indexOf(this.pickedWord);

            this.aim(order[clamp(index + direction, 0, order.length - 1)] ?? null);
        },

        pickWord(id) {
            this.seekOutput(this.wordOutput(id));
            this.pickedWord = id;
        },

        /**
         * Play from just before a word, aiming at it.
         */
        hearWord(id) {
            this.pause();
            this.seekOutput(Math.max(0, this.wordOutput(id) - HEAR_BEFORE));
            this.pickedWord = id;
            this.play(this.playhead);
        },

        /**
         * The aimed word starts where the playhead stands. Aim at the next
         * one and go on playing, so the short is timed by pausing on each
         * word in turn.
         */
        markStart() {
            if (! this.ensurePicked()) {
                return;
            }

            const id = this.pickedWord;
            const order = this.wordOrder();
            const next = order[order.indexOf(id) + 1];
            const output = clamp(this.outputNow() ?? 0, 0, Math.max(0, this.shortLength() - 0.1));
            const time = this.toSource(output);

            this.snapshot();
            sequence ??= { starts: new Map(order.map((one) => [one, this.wordOutput(one)])), drift: 0 };
            sequence.drift = clamp(output - (sequence.starts.get(id) ?? output), -MAX_DRIFT, MAX_DRIFT);
            this.placeStart(id, time);
            this.words[id].ok = true;
            this.wordsChanged();

            if (next === undefined) {
                this.toast(i18n.tapDone);
            } else {
                this.pickedWord = next;
            }

            if (! this.playing) {
                this.play(time);
            }
        },

        /**
         * Start a word exactly at a moment of the recitation. Words that
         * would now be out of order give way, and the word before runs on
         * up to it unless there is silence between them.
         */
        placeStart(id, time) {
            const words = this.words;
            const before = words.map((word) => [word.start, word.end]);
            const room = (index) => clamp(before[index][0] - before[index - 1][0], MIN_WORD, WORD_ROOM);
            let first = id;
            let last = id;

            words[id].start = round3(time);

            while (first > 0 && words[first - 1].start > words[first].start - room(first)) {
                first--;
                words[first].start = round3(Math.max(0, words[first + 1].start - room(first + 1)));
            }

            while (last < words.length - 1 && words[last + 1].start < words[last].start + room(last + 1)) {
                last++;
                words[last].start = round3(words[last - 1].start + room(last));
            }

            for (let index = Math.max(0, first - 1); index <= last; index++) {
                const word = words[index];
                const [start, end] = before[index];
                const limit = words[index + 1]?.start ?? config.tilawa.duration;
                const joined = index < words.length - 1 && end >= before[index + 1][0] - 0.06;
                let to = Math.max(end, word.start + Math.min(0.3, end - start));

                if (joined && limit - to < WORD_JOIN) {
                    to = limit;
                }

                word.end = round3(Math.max(word.start + MIN_WORD, Math.min(to, limit)));
            }
        },

        wordsChanged() {
            this.touchWords();
            this.requestDraw();
            this.updateStage(true);
        },

        toggleBreak() {
            const word = this.picked();

            if (! word) {
                return;
            }

            this.snapshot();
            word.br = ! word.br;
            this.wordsChanged();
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
                sequence = null;
                this.words = result.words.map((word) => ({ ...word }));
                this.wordsChanged();
                this.aimNearest();
                this.toast(i18n.fitted.replace(':count', result.moved));
            } catch (error) {
                this.toast(i18n.fitFailed, 'error');
            } finally {
                this.fitting = false;
            }
        },

        /**
         * A word as the render draws it: an ayah closes with its number in
         * ornate brackets.
         */
        shown(text) {
            return String(text ?? '').trim().replace(/۝\s*([٠-٩]+)/g, '﴿$1﴾');
        },

        // ── Tape: the short runs under a line that stands still ─────

        tapeWords() {
            return this.captionLines().flatMap((line) => line.words);
        },

        tapeStyle(word) {
            return `left:${word.start * TAPE_SCALE}px;width:${Math.max(2, (word.end - word.start) * TAPE_SCALE)}px`;
        },

        /**
         * Bring the tape to the playhead: at once while it plays or is held,
         * in a short glide after a jump.
         */
        moveTape() {
            const target = this.outputNow() ?? 0;
            const id = ++tapeId;

            if (this.playing || tapeHeld || Math.abs(target - tapeAt) > 8 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                tapeAt = target;

                return this.paintTape();
            }

            const glide = () => {
                if (id !== tapeId) {
                    return;
                }

                const left = target - tapeAt;

                tapeAt = Math.abs(left) < 0.003 ? target : tapeAt + left * 0.3;
                this.paintTape();

                if (tapeAt !== target) {
                    requestAnimationFrame(glide);
                }
            };

            glide();
        },

        paintTape() {
            const canvas = this.$refs.tapeCanvas;

            if (! canvas || this.tab !== 'timing' || canvas.width < 2) {
                return;
            }

            const context = canvas.getContext('2d');
            const dpr = window.devicePixelRatio || 1;
            const width = canvas.width;
            const height = canvas.height;
            const scale = TAPE_SCALE * dpr;
            const centre = width / 2;
            const at = (time) => centre + (time - tapeAt) * scale;
            const top = TAPE_LANE * dpr;
            const bottom = height - TAPE_RULER * dpr;
            const middle = (top + bottom) / 2;
            const reach = (bottom - top) / 2 - 5 * dpr;
            const length = this.shortLength();
            const from = Math.max(0, tapeAt - centre / scale);
            const to = Math.min(length, tapeAt + centre / scale);

            this.$refs.tapeLane.style.transform = `translateX(${centre / dpr - tapeAt * TAPE_SCALE}px)`;
            this.$refs.tapeTime.textContent = this.clock(tapeAt, 2);

            context.clearRect(0, 0, width, height);
            context.fillStyle = 'rgba(255,255,255,.035)';
            context.fillRect(at(from), 0, at(to) - at(from), height);

            if (shortPeaks) {
                const samples = Math.round(TAPE_BAR * PEAK_RATE);
                const bar = Math.max(1, TAPE_BAR * scale * 0.62);

                for (let n = Math.floor(from / TAPE_BAR); n * TAPE_BAR < to; n++) {
                    let level = 0;

                    for (let i = n * samples; i < (n + 1) * samples; i++) {
                        level = Math.max(level, shortPeaks[i] ?? 0);
                    }

                    const half = Math.max(dpr, level * reach);

                    context.fillStyle = n * TAPE_BAR < tapeAt ? '#e9c46a' : 'rgba(255,255,255,.34)';
                    context.fillRect(at(n * TAPE_BAR), middle - half, bar, half * 2);
                }
            }

            context.font = `${10 * dpr}px system-ui, sans-serif`;
            context.textBaseline = 'middle';

            for (let half = Math.ceil(from * 2); half <= to * 2; half++) {
                const x = Math.round(at(half / 2));
                const whole = half % 2 === 0;

                context.fillStyle = 'rgba(255,255,255,.22)';
                context.fillRect(x, bottom, dpr, (whole ? 6 : 3) * dpr);

                if (whole) {
                    context.fillStyle = 'rgba(255,255,255,.45)';
                    context.fillText(this.clock(half / 2, 0), x + 4 * dpr, bottom + TAPE_RULER * dpr * 0.58);
                }
            }
        },

        /**
         * Press on the tape: it stops when playing; when stopped, a click
         * brings that point under the line and a drag rolls the tape.
         */
        tapeDown(event) {
            if (event.button !== 0) {
                return;
            }

            event.preventDefault();

            const wasPlaying = this.playing;
            let startX = event.clientX;
            let from = null;

            this.follow((moveEvent) => {
                if (from === null) {
                    if (Math.abs(moveEvent.clientX - startX) < 4) {
                        return;
                    }

                    this.pause();
                    tapeHeld = true;
                    startX = moveEvent.clientX;
                    from = this.outputNow() ?? 0;
                }

                this.seekOutput(from - (moveEvent.clientX - startX) / TAPE_SCALE, true);
            }, (upEvent) => {
                tapeHeld = false;

                if (from !== null) {
                    if (Math.abs((this.outputNow() ?? 0) - from) > 1) {
                        sequence = null;
                        this.aimNearest();
                    }

                    return;
                }

                if (wasPlaying) {
                    return this.pause();
                }

                const box = this.$refs.tape.getBoundingClientRect();

                this.seekOutput(tapeAt + (upEvent.clientX - box.left - box.width / 2) / TAPE_SCALE, true);
            });
        },

        /**
         * Take the start of a word and put it somewhere else on the tape. A
         * running tape is only stopped: the flag came by under the pointer.
         */
        flagDown(event, id) {
            if (this.playing) {
                return this.tapeDown(event);
            }

            if (event.button !== 0) {
                return;
            }

            event.preventDefault();

            const before = JSON.stringify(this.words);
            const from = this.wordOutput(id);
            const startX = event.clientX;
            let moved = false;

            this.follow((moveEvent) => {
                const shift = moveEvent.clientX - startX;

                if (! moved) {
                    if (Math.abs(shift) < 3) {
                        return;
                    }

                    moved = true;
                    sequence = null;
                    this.snapshot();
                }

                this.words = JSON.parse(before);
                this.placeStart(id, this.toSource(clamp(from + shift / TAPE_SCALE, 0, Math.max(0, this.shortLength() - 0.1))));
                this.words[id].ok = true;
                this.touchWords(false);
                this.updateStage(true);
            }, () => {
                if (moved) {
                    this.wordsChanged();
                }

                this.pickWord(id);
            });
        },

        // ── Backgrounds ─────────────────────────────────────────────

        pickBackground(key) {
            this.look.background = key;
            this.look.background_auto = false;
        },

        /**
         * The themes that have photos, in their usual order.
         */
        backgroundThemes() {
            return config.themes.filter((theme) => this.backgrounds.some((item) => item.theme === theme.value));
        },

        /**
         * The photos of the open theme; the qari's portrait suits them all.
         */
        shownBackgrounds() {
            return this.backgrounds.filter((item) => this.backgroundTheme === null || item.theme === null || item.theme === this.backgroundTheme);
        },

        /**
         * Open on the theme of the ayat, or of the photo in use.
         */
        startingTheme() {
            const themes = this.backgroundThemes().map((theme) => theme.value);
            const own = this.backgrounds.find((item) => item.key === this.look.background)?.theme;

            return [this.subtitles.theme, own].find((theme) => themes.includes(theme)) ?? null;
        },

        /**
         * Take the photo chosen for the theme of the ayat, unless one was
         * picked by hand.
         */
        followTheme(key) {
            if (key && this.look.background_auto && this.backgrounds.some((item) => item.key === key)) {
                this.look.background = key;
            }

            this.backgroundTheme = this.startingTheme();
        },

        addBackground(item) {
            if (! item) {
                return;
            }

            const libraryCount = this.backgrounds.filter((one) => one.kind === 'library').length;

            this.backgrounds.splice(libraryCount, 0, item);
            this.pickBackground(item.key);
            this.backgroundTheme = item.theme;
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

        /**
         * A button clicked with the mouse lets go of the keyboard, so Space
         * and Enter keep playing and timing instead of pressing it again.
         */
        releaseFocus(event) {
            if (event.detail > 0) {
                event.target.closest?.('button')?.blur();
            }
        },

        onKey(event) {
            const target = event.target;
            const typing = target && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)) && target.type !== 'checkbox' && target.type !== 'range';

            if (this.confirmDiscard || this.confirmLeftover || this.removingBackground || this.shortcutsOpen || typing) {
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

                    return event.repeat ? null : this.togglePlay();
                case 'Enter':
                case 'NumpadEnter':
                    if (target && ['BUTTON', 'A'].includes(target.tagName)) {
                        return;
                    }

                    handled();

                    if (event.repeat) {
                        return;
                    }

                    return this.tab === 'timing' && this.words.length ? this.markStart() : this.playShort();
                case 'ArrowLeft':
                case 'ArrowRight': {
                    handled();
                    const step = (event.shiftKey ? 1 : (event.altKey ? 1 / 30 : 0.1)) * (code === 'ArrowRight' ? 1 : -1);

                    if (this.tab === 'audio') {
                        return this.seek(this.playhead + step);
                    }

                    return event.shiftKey ? this.seekOutput((this.outputNow() ?? 0) + step) : this.nudge(step);
                }
                case 'Home':
                    handled();

                    return this.seek(this.edit.in);
                case 'End':
                    handled();

                    return this.seek(this.edit.out);
                case 'Slash':
                    if (event.shiftKey) {
                        handled();
                        this.shortcutsOpen = true;
                    }

                    return;
            }

            if (this.tab === 'timing' && this.words.length && ['Comma', 'Period'].includes(code)) {
                handled();

                return this.aimStep(code === 'Period' ? 1 : -1);
            }

            if (this.tab === 'audio') {
                this.onCutKey(event, handled);
            }
        },

        /**
         * Keys that change the cut work only where the cut is seen.
         */
        onCutKey(event, handled) {
            switch (event.code) {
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
                case 'KeyN':
                    if (! this.picking() || event.repeat) {
                        return;
                    }

                    handled();

                    return this.pickAt === null ? this.confirmPick() : this.pickAnother();
                case 'KeyP':
                    handled();

                    return this.selection ? this.playSelection() : this.togglePlay();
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
                case 'Delete':
                case 'Backspace':
                    if (this.selectedCut !== null) {
                        handled();
                        this.removeCut(this.selectedCut);
                    }

                    return;
                case 'Escape':
                    this.selection = null;
                    this.cutMark = null;
                    this.selectedCut = null;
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
