<div class="sb"
     x-data="{
         types: @js(\App\Livewire\Admin\BackgroundLibrary::TYPES),
         limit: @js(\App\Livewire\Admin\BackgroundLibrary::MAX_MEGABYTES * 1024 * 1024),
         texts: @js(\App\Livewire\Admin\BackgroundLibrary::problems()),
         themes: @js(array_column($themes, 'value')),
         theme: @js($themes[0]->value),
         moving: null,
         waiting: [],
         total: 0,
         done: 0,
         progress: 0,
         fetching: false,
         problems: [],
         over: false,
         at: null,
         init() {
             const asked = new URLSearchParams(location.search).get('theme');
             if (this.themes.includes(asked)) this.theme = asked;
         },
         open(theme) {
             this.theme = theme;
             const url = new URL(location.href);
             url.searchParams.set('theme', theme);
             history.replaceState(history.state, '', url);
         },
         moveTo(theme) {
             const { key, theme: from } = this.moving;
             this.moving = null;
             if (theme !== from) $wire.move(key, theme);
         },
         carriesFiles(event) { return [...(event.dataTransfer?.types || [])].includes('Files') },
         add(items) {
             const list = [...(items || [])].map(item => ({ item, theme: this.theme }));
             if (list.length === 0) return;
             const idle = this.total === 0;
             if (idle) this.problems = [];
             this.waiting.push(...list);
             this.total += list.length;
             if (idle) this.run();
         },
         async run() {
             let kept = 0;
             while (this.waiting.length > 0) {
                 const { item, theme } = this.waiting.shift();
                 this.progress = 0;
                 this.fetching = typeof item === 'string';
                 const problem = this.fetching ? await this.fetchLink(item, theme) : await this.send(item, theme);
                 problem ? this.problems.push({ name: this.fetching ? item : item.name, problem }) : kept++;
                 this.done++;
             }
             this.total = 0;
             this.done = 0;
             if (kept > 0) this.$dispatch('admin-toast', { message: kept === 1 ? @js(__('Photo added.')) : @js(__('Photos added.')) });
         },
         async send(file, theme) {
             if (! this.types.includes(file.type)) return this.texts.type;
             if (file.size > this.limit) return this.texts.size;
             try {
                 await new Promise((resolve, reject) => $wire.upload('upload', file, resolve, reject, (event) => { this.progress = event.detail.progress }));
                 return await $wire.keep(theme);
             } catch (error) {
                 return this.texts.failed;
             }
         },
         async fetchLink(link, theme) {
             try {
                 return await $wire.keepLink(link, theme);
             } catch (error) {
                 return this.texts.failed;
             }
         },
         paste(event) {
             const files = [...(event.clipboardData?.files || [])];
             if (files.length > 0) { event.preventDefault(); this.add(files); return }
             const text = (event.clipboardData?.getData('text') || '').trim();
             const links = text.match(/(?:https?:\/\/)?(?:[\w-]+\.)*(?:pinterest\.[a-z.]{2,6}|pin\.it|pinimg\.com)\/\S+/gi);
             if (links) { event.preventDefault(); this.add(new Set(links)) }
             else if (/^https?:\/\//i.test(text)) { this.problems = [...(this.total > 0 ? this.problems : []), { name: text, problem: this.texts.site }] }
         },
         shown() { return [...this.$root.querySelectorAll('[data-photo]')].filter(photo => photo.dataset.theme === this.theme) },
         photos() { return this.shown().map(photo => photo.dataset.photo) },
         askRemoveShown() { const key = this.shown()[this.at].dataset.key; this.at = null; $wire.askRemove(key) },
         move(step) { const count = this.photos().length; this.at = (this.at + step + count) % count },
         key(event) {
             if (this.at === null) return;
             const rtl = document.documentElement.dir === 'rtl';
             switch (event.key) {
                 case 'Escape': this.at = null; break;
                 case 'ArrowLeft': this.move(rtl ? 1 : -1); break;
                 case 'ArrowRight': this.move(rtl ? -1 : 1); break;
                 default: return;
             }
             event.preventDefault();
         },
     }"
     @paste.window="paste($event)"
     @keydown.window="key($event)"
     @dragover.window="if (carriesFiles($event)) { $event.preventDefault(); over = true }"
     @dragleave.window="if ($event.relatedTarget === null) over = false"
     @drop.window="if (carriesFiles($event)) { $event.preventDefault(); over = false; add($event.dataTransfer.files) }">

    <template x-if="problems.length > 0">
        <div class="alert alert-error sb-problems" role="alert">
            <ul>
                <template x-for="(item, index) in problems" :key="index">
                    <li><bdi x-text="item.name"></bdi><span x-text="item.problem"></span></li>
                </template>
            </ul>
            <button type="button" class="btn-icon" @click="problems = []" aria-label="{{ __('Close') }}"><i class="fas fa-xmark"></i></button>
        </div>
    </template>

    <nav class="cb-stages sb-themes" role="tablist" aria-label="{{ __('Themes') }}">
        @foreach($themes as $option)
            <button type="button" role="tab" class="cb-stage" wire:key="sb-theme-{{ $option->value }}"
                    @click="open('{{ $option->value }}')"
                    :aria-selected="theme === '{{ $option->value }}'"
                    :class="{ 'is-active': theme === '{{ $option->value }}' }">
                <i class="{{ $option->icon() }}"></i>
                <span>{{ $option->label() }}</span>
                <span class="cb-count">{{ $counts[$option->value] ?? 0 }}</span>
            </button>
        @endforeach
    </nav>

    <div class="sb-grid" x-cloak>
        <label class="sb-add" wire:key="sb-add" :class="{ 'is-over': over, 'is-busy': total > 0 }">
            <input type="file" class="ps-file" accept="{{ implode(',', \App\Livewire\Admin\BackgroundLibrary::TYPES) }}" multiple @change="add($event.target.files); $event.target.value = ''">
            <span class="sb-add-idle" x-show="total === 0">
                <i class="fas fa-plus"></i>
                <strong>{{ __('Drop or choose photos, or paste a Pinterest link') }}</strong>
            </span>
            <span class="sb-add-busy" x-show="total > 0" x-cloak role="status">
                <i class="fas fa-circle-notch fa-spin"></i>
                <strong dir="ltr" x-text="Math.min(done + 1, total) + ' / ' + total"></strong>
                <span class="ps-uploading-bar" x-show="! fetching"><span :style="'width:' + progress + '%'"></span></span>
            </span>
        </label>

        @foreach($photos as $photo)
            @php($used = $usage[$photo['key']]['total'] ?? 0)
            <div class="sb-photo" wire:key="sb-{{ $photo['theme'] }}-{{ $photo['key'] }}" x-show="theme === '{{ $photo['theme'] }}'">
                <button type="button" class="sb-open" data-photo="{{ $photo['url'] }}" data-key="{{ $photo['key'] }}" data-theme="{{ $photo['theme'] }}" @click="at = photos().indexOf($el.dataset.photo)" aria-label="{{ __('View photo') }}">
                    <img src="{{ $photo['url'] }}" alt="" loading="lazy">
                </button>
                <span class="sb-used">{{ trans_choice('{0} Not used yet|{1} In one short|[2,*] In :count shorts', $used) }}</span>
                <div class="sb-tools">
                    <button type="button" class="sb-tool" @click="moving = { key: '{{ $photo['key'] }}', theme: '{{ $photo['theme'] }}' }" title="{{ __('Change theme') }}" aria-label="{{ __('Change theme') }}"><i class="fas fa-tag"></i></button>
                    @if($removable)
                        <button type="button" class="sb-tool sb-remove" wire:click="askRemove('{{ $photo['key'] }}')" title="{{ __('Remove photo') }}" aria-label="{{ __('Remove photo') }}"><i class="fas fa-trash-can"></i></button>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <template x-if="moving !== null">
        <div class="modal-backdrop" @click.self="moving = null" @keydown.escape.window="moving = null">
            <div class="modal" role="dialog" aria-modal="true" aria-labelledby="sb-move-title" style="max-width:480px">
                <div class="modal-title" id="sb-move-title">{{ __('Change theme') }}</div>
                <div class="sb-choices">
                    @foreach($themes as $option)
                        <button type="button" class="sb-choice" @click="moveTo('{{ $option->value }}')"
                                :class="{ 'is-on': moving?.theme === '{{ $option->value }}' }" :aria-pressed="moving?.theme === '{{ $option->value }}'">
                            <i class="{{ $option->icon() }}"></i> {{ $option->label() }}
                        </button>
                    @endforeach
                </div>
            </div>
        </div>
    </template>

    {{-- The whole photo, uncropped --}}
    <template x-if="at !== null">
        <div class="sh-player" role="dialog" aria-modal="true" aria-label="{{ __('View photo') }}">
            <div class="sh-player-backdrop" @click="at = null"></div>
            <div class="sb-view">
                <img :src="photos()[at]" alt="">
                <div class="sb-view-bar">
                    <button type="button" class="sh-player-close" @click="move(-1)" aria-label="{{ __('Previous') }}"><i class="fas fa-chevron-right sh-flip"></i></button>
                    <span class="sh-player-count" dir="ltr" x-text="(at + 1) + ' / ' + photos().length"></span>
                    <button type="button" class="sh-player-close" @click="move(1)" aria-label="{{ __('Next') }}"><i class="fas fa-chevron-left sh-flip"></i></button>
                    @if($removable)
                        <button type="button" class="sh-player-close sb-view-remove" @click="askRemoveShown()" title="{{ __('Remove photo') }}" aria-label="{{ __('Remove photo') }}"><i class="fas fa-trash-can"></i></button>
                    @endif
                    <button type="button" class="sh-player-close" @click="at = null" aria-label="{{ __('Close') }}" x-init="$el.focus()"><i class="fas fa-xmark"></i></button>
                </div>
            </div>
        </div>
    </template>

    @if($removing !== null)
        <div class="modal-backdrop" wire:key="sb-removing" wire:click.self="cancelRemove" x-data @keydown.escape.window="$wire.cancelRemove()">
            <div class="modal" role="dialog" aria-modal="true" aria-labelledby="sb-remove-title" style="max-width:480px">
                <div class="modal-title" id="sb-remove-title"><i class="fas fa-trash-can" style="color:var(--red)"></i> {{ __('Remove this photo?') }}</div>
                <p class="cb-modal-text">
                    {{ __('Shorts already made with it keep it. New shorts cannot pick it any more.') }}
                    @if($unmade > 0)
                        {{ trans_choice('{1} One short that is not made yet uses it and gets another photo instead.|[2,*] :count shorts that are not made yet use it and get another photo instead.', $unmade) }}
                    @endif
                </p>
                <div class="cb-modal-actions">
                    <button type="button" wire:click="cancelRemove" class="btn btn-ghost">{{ __('Keep it') }}</button>
                    <button type="button" wire:click="remove" class="btn btn-danger" wire:loading.attr="disabled" wire:target="remove">
                        <i class="fas fa-trash-can"></i> {{ __('Remove photo') }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
