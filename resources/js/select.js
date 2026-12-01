const PANEL_MAX_HEIGHT = 320;
const SEARCH_THRESHOLD = 7;
const GAP = 6;
const EDGE = 8;

const normalize = (text) => String(text ?? '')
    .toLowerCase()
    .normalize('NFKD')
    .replace(/[ؐ-ًؚ-ٰٟۖ-ۭـ]/g, '')
    .replace(/[أإآٱ]/g, 'ا')
    .replace(/ى/g, 'ي')
    .replace(/ة/g, 'ه')
    .trim();

const xSelect = (searchable = null) => ({
    open: false,
    query: '',
    active: 0,
    items: [],
    value: '',
    label: '',
    searchable: false,
    dropUp: false,
    panelStyle: '',

    init() {
        this.read();
        this.observer = new MutationObserver(() => this.read());
        this.observer.observe(this.$refs.select, { childList: true, subtree: true, characterData: true, attributes: true });
        this.reposition = () => { if (this.open) this.place(); };
        window.addEventListener('resize', this.reposition);
        window.addEventListener('scroll', this.reposition, true);
        this.$watch('query', () => { this.active = this.firstEnabled(0, 1); this.$nextTick(() => this.scrollActive()); });
    },

    destroy() {
        this.observer?.disconnect();
        window.removeEventListener('resize', this.reposition);
        window.removeEventListener('scroll', this.reposition, true);
    },

    read() {
        const select = this.$refs.select;
        this.items = [...select.options].map((option) => ({
            value: option.value,
            label: option.textContent.trim(),
            disabled: option.disabled,
        }));
        this.value = select.value;
        const chosen = select.options[select.selectedIndex];
        this.label = chosen ? chosen.textContent.trim() : '';
        this.searchable = searchable ?? this.items.length > SEARCH_THRESHOLD;
    },

    get filtered() {
        const needle = normalize(this.query);
        return needle ? this.items.filter((item) => normalize(item.label).includes(needle)) : this.items;
    },

    toggle() {
        this.open ? this.close() : this.openMenu();
    },

    openMenu() {
        if (this.$refs.select.disabled) return;
        this.read();
        this.query = '';
        const current = this.filtered.findIndex((item) => item.value === this.value);
        this.active = current >= 0 ? current : this.firstEnabled(0, 1);
        this.open = true;
        this.$nextTick(() => {
            this.place();
            (this.searchable ? this.$refs.search : this.$refs.panel).focus({ preventScroll: true });
            this.scrollActive();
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
        const below = viewportHeight - rect.bottom - EDGE;
        const above = rect.top - EDGE;
        const wanted = Math.min(PANEL_MAX_HEIGHT, this.$refs.panel.scrollHeight || PANEL_MAX_HEIGHT);
        this.dropUp = below < wanted + GAP && above > below;

        const width = Math.min(Math.max(rect.width, 220), viewportWidth - EDGE * 2);
        const rtl = getComputedStyle(this.$refs.trigger).direction === 'rtl';
        let left = rtl ? rect.right - width : rect.left;
        left = Math.min(Math.max(left, EDGE), viewportWidth - width - EDGE);

        const room = Math.max(160, (this.dropUp ? above : below) - GAP);
        const vertical = this.dropUp
            ? `bottom:${viewportHeight - rect.top + GAP}px`
            : `top:${rect.bottom + GAP}px`;

        this.panelStyle = `${vertical};left:${left}px;width:${width}px;max-height:${Math.min(PANEL_MAX_HEIGHT, room)}px`;
    },

    firstEnabled(start, step) {
        const list = this.filtered;
        for (let index = start; index >= 0 && index < list.length; index += step) {
            if (!list[index].disabled) return index;
        }
        return -1;
    },

    move(step) {
        const list = this.filtered;
        if (list.length === 0) return;
        let index = this.active;
        for (let tries = 0; tries < list.length; tries++) {
            index = (index + step + list.length) % list.length;
            if (!list[index].disabled) break;
        }
        this.active = index;
        this.scrollActive();
    },

    moveTo(index) {
        this.active = this.firstEnabled(index, index === 0 ? 1 : -1);
        this.scrollActive();
    },

    scrollActive() {
        this.$refs.list?.querySelector(`[data-index="${this.active}"]`)?.scrollIntoView({ block: 'nearest' });
    },

    choose(index) {
        const item = this.filtered[index];
        if (!item || item.disabled) return;
        const select = this.$refs.select;
        if (select.value !== item.value) {
            select.value = item.value;
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }
        this.read();
        this.close();
    },
});

document.addEventListener('alpine:init', () => {
    window.Alpine.data('xSelect', xSelect);
});

document.addEventListener('livewire:init', () => {
    window.Livewire.hook('commit', ({ succeed }) => {
        succeed(() => requestAnimationFrame(() => window.dispatchEvent(new CustomEvent('xs-sync'))));
    });
});
