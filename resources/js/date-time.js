const PANEL_WIDTH = 304;
const GAP = 6;
const EDGE = 8;
const MINUTE_STEP = 5;

const pad = (number) => String(number).padStart(2, '0');

const parse = (text) => {
    const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(text ?? '');

    return match
        ? { year: +match[1], month: +match[2] - 1, day: +match[3], hour: +match[4], minute: +match[5] }
        : null;
};

const dayKey = (date) => `${date.getUTCFullYear()}-${pad(date.getUTCMonth() + 1)}-${pad(date.getUTCDate())}`;

const locale = () => (document.documentElement.lang || 'en').startsWith('ar') ? 'ar-EG-u-nu-latn' : 'en-GB';

/**
 * Dates are wall-clock text (Y-m-d\TH:i) in whatever timezone the server means,
 * so everything is worked out in UTC and the browser's own timezone never leaks in.
 */
const xDateTime = (now) => ({
    open: false,
    value: '',
    draft: null,
    view: null,
    dropUp: false,
    panelStyle: '',

    init() {
        this.read();
        this.$nextTick(() => this.read());
        this.reposition = () => { if (this.open) this.place(); };
        window.addEventListener('resize', this.reposition);
        window.addEventListener('scroll', this.reposition, true);
    },

    destroy() {
        window.removeEventListener('resize', this.reposition);
        window.removeEventListener('scroll', this.reposition, true);
    },

    read() {
        this.value = this.$refs.input.value;
        this.draft = parse(this.value);
    },

    text(date, options) {
        return new Intl.DateTimeFormat(locale(), { timeZone: 'UTC', ...options }).format(date);
    },

    get label() {
        const chosen = parse(this.value);

        return chosen
            ? this.text(new Date(Date.UTC(chosen.year, chosen.month, chosen.day, chosen.hour, chosen.minute)), {
                weekday: 'long', day: 'numeric', month: 'long', hour: 'numeric', minute: '2-digit', hour12: true,
            })
            : '';
    },

    get monthLabel() {
        return this.view ? this.text(new Date(Date.UTC(this.view.year, this.view.month, 1)), { month: 'long', year: 'numeric' }) : '';
    },

    get weekStart() {
        return locale().startsWith('ar') ? 6 : 1;
    },

    get weekdays() {
        return [...Array(7).keys()].map((index) => {
            const date = new Date(Date.UTC(2023, 0, 1 + this.weekStart + index));

            return { key: index, short: this.text(date, { weekday: locale().startsWith('ar') ? 'narrow' : 'short' }), long: this.text(date, { weekday: 'long' }) };
        });
    },

    get cells() {
        if (!this.view) return [];

        const first = new Date(Date.UTC(this.view.year, this.view.month, 1));
        const lead = (first.getUTCDay() - this.weekStart + 7) % 7;
        const days = new Date(Date.UTC(this.view.year, this.view.month + 1, 0)).getUTCDate();
        const chosen = this.draft ? `${this.draft.year}-${pad(this.draft.month + 1)}-${pad(this.draft.day)}` : '';
        const today = now.slice(0, 10);

        return [...Array(Math.ceil((lead + days) / 7) * 7).keys()].map((index) => {
            const date = new Date(Date.UTC(this.view.year, this.view.month, 1 - lead + index));
            const key = dayKey(date);

            return {
                key,
                day: date.getUTCDate(),
                label: this.text(date, { weekday: 'long', day: 'numeric', month: 'long' }),
                outside: date.getUTCMonth() !== this.view.month,
                disabled: key < today,
                today: key === today,
                selected: key === chosen,
            };
        });
    },

    get atFirstMonth() {
        return !this.view || `${this.view.year}-${pad(this.view.month + 1)}` <= now.slice(0, 7);
    },

    get hour() {
        return this.draft ? this.draft.hour % 12 || 12 : 12;
    },

    get minute() {
        return this.draft ? pad(this.draft.minute) : '00';
    },

    get afternoon() {
        return (this.draft?.hour ?? 0) >= 12;
    },

    toggle() {
        this.open ? this.close() : this.openPanel();
    },

    openPanel() {
        this.read();
        const start = this.draft ?? parse(now);
        this.view = { year: start.year, month: start.month };
        this.open = true;
        this.$nextTick(() => {
            this.place();
            (this.$refs.days.querySelector('.is-selected') ?? this.$refs.panel).focus({ preventScroll: true });
        });
    },

    close(refocus = true) {
        if (!this.open) return;
        this.open = false;
        if (refocus) this.$refs.trigger.focus({ preventScroll: true });
    },

    outside(event) {
        if (!this.$refs.trigger.contains(event.target)) this.close(false);
    },

    place() {
        const rect = this.$refs.trigger.getBoundingClientRect();
        const viewportWidth = document.documentElement.clientWidth;
        const viewportHeight = window.innerHeight;
        const wanted = this.$refs.panel.scrollHeight;
        const below = viewportHeight - rect.bottom - EDGE;
        const above = rect.top - EDGE;
        this.dropUp = below < wanted + GAP && above > below;

        const width = Math.min(PANEL_WIDTH, viewportWidth - EDGE * 2);
        const rtl = getComputedStyle(this.$refs.trigger).direction === 'rtl';
        const left = Math.min(Math.max(rtl ? rect.right - width : rect.left, EDGE), viewportWidth - width - EDGE);
        const top = this.dropUp ? rect.top - GAP - wanted : rect.bottom + GAP;

        this.panelStyle = `top:${Math.max(EDGE, Math.min(top, viewportHeight - wanted - EDGE))}px;left:${left}px;width:${width}px`;
    },

    shiftMonth(step) {
        if (step < 0 && this.atFirstMonth) return;
        const date = new Date(Date.UTC(this.view.year, this.view.month + step, 1));
        this.view = { year: date.getUTCFullYear(), month: date.getUTCMonth() };
        this.$nextTick(() => this.place());
    },

    pickDay(key) {
        if (key < now.slice(0, 10)) return;
        const day = parse(`${key}T00:00`);
        const time = this.draft ?? { hour: 20, minute: 0 };
        this.commit({ ...day, hour: time.hour, minute: time.minute });
        this.view = { year: day.year, month: day.month };
    },

    /** Arrow keys walk the days, and past the edge of a month into the next. */
    walk(event) {
        const forward = getComputedStyle(this.$refs.days).direction === 'rtl' ? 'ArrowLeft' : 'ArrowRight';
        const steps = { ArrowUp: -7, ArrowDown: 7, ArrowLeft: forward === 'ArrowLeft' ? 1 : -1, ArrowRight: forward === 'ArrowRight' ? 1 : -1 };
        const from = parse(`${event.target.dataset.key}T00:00`);

        if (!(event.key in steps) || !from) return;

        event.preventDefault();
        const date = new Date(Date.UTC(from.year, from.month, from.day + steps[event.key]));
        const key = dayKey(date);

        if (key < now.slice(0, 10)) return;

        this.view = { year: date.getUTCFullYear(), month: date.getUTCMonth() };
        this.$nextTick(() => this.$refs.days.querySelector(`[data-key="${key}"]`)?.focus({ preventScroll: true }));
    },

    shiftHour(step) {
        this.setTime((this.time().hour + step + 24) % 24, this.time().minute);
    },

    shiftMinute(step) {
        const { hour, minute } = this.time();
        const next = step > 0
            ? (Math.floor(minute / MINUTE_STEP) + 1) * MINUTE_STEP
            : (Math.ceil(minute / MINUTE_STEP) - 1) * MINUTE_STEP;
        this.setTime(hour, (next + 60) % 60);
    },

    typeHour(field) {
        const typed = parseInt(field.value, 10);
        if (typed >= 1 && typed <= 12) this.setTime((typed % 12) + (this.afternoon ? 12 : 0), this.time().minute);
        field.value = this.hour;
    },

    typeMinute(field) {
        const typed = parseInt(field.value, 10);
        if (typed >= 0 && typed <= 59) this.setTime(this.time().hour, typed);
        field.value = this.minute;
    },

    setAfternoon(afternoon) {
        this.setTime((this.time().hour % 12) + (afternoon ? 12 : 0), this.time().minute);
    },

    time() {
        return this.draft ?? { hour: 20, minute: 0 };
    },

    setTime(hour, minute) {
        const day = this.draft ?? parse(now);
        this.commit({ year: day.year, month: day.month, day: day.day, hour, minute });
    },

    commit(parts) {
        this.draft = parts;
        this.value = `${parts.year}-${pad(parts.month + 1)}-${pad(parts.day)}T${pad(parts.hour)}:${pad(parts.minute)}`;
        this.$refs.input.value = this.value;
        this.$refs.input.dispatchEvent(new Event('input', { bubbles: true }));
        this.$refs.input.dispatchEvent(new Event('change', { bubbles: true }));
    },
});

document.addEventListener('alpine:init', () => {
    window.Alpine.data('xDateTime', xDateTime);
});
