<div class="cb cb--short lv sh">
    @if($this->isWorking || $this->isSending)
        <div wire:poll.5s class="lv-poll" aria-hidden="true"></div>
    @endif

    {{-- Stages --}}
    <div class="cb-bar">
        <nav class="cb-stages" role="tablist" aria-label="{{ __('Stages') }}">
            @foreach(\App\Livewire\Admin\Shorts::STAGES as $key)
                <button type="button" role="tab" wire:key="sh-stage-{{ $key }}"
                        wire:click="selectStage('{{ $key }}')"
                        aria-selected="{{ $stage === $key ? 'true' : 'false' }}"
                        class="cb-stage cb-stage--{{ $key }} {{ $stage === $key ? 'is-active' : '' }}">
                    <i class="{{ \App\Livewire\Admin\Shorts::STAGE_ICONS[$key] }}"></i>
                    <span>{{ \App\Livewire\Admin\Shorts::stageName($key) }}</span>
                    <span class="cb-count">{{ $this->counts[$key] }}</span>
                    @if($key === 'make' && $this->counts['failed'] > 0)
                        <span class="lv-alert-dot" title="{{ __('Failed') }}: {{ $this->counts['failed'] }}"></span>
                    @endif
                </button>
            @endforeach
        </nav>

        <div class="cb-tools">
            <label class="cb-search">
                <i class="fas fa-magnifying-glass"></i>
                <input type="search" wire:model.live.debounce.350ms="search" placeholder="{{ __('Search by title or qari') }}" aria-label="{{ __('Search') }}">
            </label>
            @if($stage !== 'pick')
                <x-select wire:model.live="qari" class="cb-select" aria-label="{{ __('Qari') }}">
                    <option value="">{{ __('All qaris') }}</option>
                    @foreach($this->qaris as $q)
                        <option value="{{ $q->id }}" wire:key="sh-qari-{{ $q->id }}">{{ $q->name }}</option>
                    @endforeach
                </x-select>
            @endif
        </div>
    </div>

    {{-- Stage toolbar --}}
    @if($stage === 'make' && $this->items->isNotEmpty())
        @php($inMaking = $this->counts['make'] - $this->counts['failed'])
        <div class="lv-toolbar">
            <span class="lv-toolbar-note">
                {{ trans_choice('{0} Nothing is being made right now.|{1} One short is being made.|[2,*] :count shorts are being made.', $inMaking) }}
            </span>
            @if($this->counts['failed'] > 0)
                <div class="lv-toolbar-end">
                    <button type="button" class="btn btn-primary btn-sm" wire:click="retryFailed" wire:loading.attr="disabled" wire:target="retryFailed">
                        <i class="fas fa-rotate-right"></i> {{ trans_choice('{1} Retry the failed short|[2,*] Retry the :count failed shorts', $this->counts['failed']) }}
                    </button>
                </div>
            @endif
        </div>
    @elseif($stage === 'review' && $this->items->isNotEmpty())
        <div class="lv-toolbar">
            <span class="lv-toolbar-note" x-show="$wire.selected.length === 0">
                {{ trans_choice('{1} One short waits for your eyes.|[2,*] :count shorts wait for your eyes.', $this->counts['review']) }}
            </span>
            <span class="lv-picked" x-show="$wire.selected.length > 0" x-cloak><strong x-text="$wire.selected.length"></strong> {{ __('selected') }}</span>
            <div class="lv-toolbar-end">
                <button type="button" class="btn btn-ghost btn-sm" x-show="$wire.selected.length > 0" x-cloak wire:click="approveSelected" wire:loading.attr="disabled" wire:target="approveSelected">
                    <i class="fas fa-check-double"></i> {{ __('Approve selected') }}
                </button>
                <button type="button" class="btn btn-primary btn-sm" wire:click="openPlayer">
                    <i class="fas fa-circle-play"></i> {{ __('Watch and decide') }}
                </button>
            </div>
        </div>
    @elseif($stage === 'live' && ($this->missingCount > 0 || $missing))
        <div class="lv-toolbar">
            <button type="button" wire:click="toggleMissing" class="cb-kind {{ $missing ? 'is-active' : '' }}">
                <i class="fas fa-triangle-exclamation"></i> {{ __('Missing a channel') }}
                <span class="cb-count">{{ $this->missingCount }}</span>
            </button>
        </div>
    @endif

    {{-- Pick: recitations to cut shorts from --}}
    @if($stage === 'pick')
        @php($rows = $this->pickList->take($limit))
        @php($pickedIds = array_map('intval', $picked))
        @php($pickedRows = $this->pickedTilawat)
        <div class="lv-pickdesk"
             x-data="{
                 last: null,
                 playing: null,
                 paused: true,
                 current: 0,
                 total: 0,
                 boxes() { return [...$root.querySelectorAll('.lv-row .lv-check')] },
                 pickedIds() { return ($wire.picked || []).map(Number) },
                 toggle(event, id) {
                     const ids = this.boxes().map(box => Number(box.value));
                     let span = [id];
                     if (event.shiftKey && this.last !== null && ids.includes(this.last)) {
                         const from = ids.indexOf(this.last), to = ids.indexOf(id);
                         span = ids.slice(Math.min(from, to), Math.max(from, to) + 1);
                     }
                     this.last = id;
                     const picked = new Set(this.pickedIds());
                     span.forEach(x => event.target.checked ? picked.add(x) : picked.delete(x));
                     $wire.$set('picked', [...picked]);
                 },
                 player() {
                     if (! this.$root._shAudio) {
                         const audio = new Audio();
                         audio.preload = 'none';
                         audio.addEventListener('timeupdate', () => this.current = audio.currentTime);
                         audio.addEventListener('loadedmetadata', () => this.total = audio.duration);
                         audio.addEventListener('play', () => this.paused = false);
                         audio.addEventListener('pause', () => this.paused = true);
                         audio.addEventListener('ended', () => this.playing = null);
                         this.$root._shAudio = audio;
                     }
                     return this.$root._shAudio;
                 },
                 listen(id, url) {
                     const audio = this.player();
                     if (this.playing === id) { audio.paused ? audio.play() : audio.pause(); return }
                     this.playing = id;
                     this.current = 0;
                     this.total = 0;
                     audio.src = url;
                     audio.play().catch(() => this.playing = null);
                 },
                 seek(event) {
                     if (! this.total) return;
                     const rect = event.currentTarget.getBoundingClientRect();
                     const rtl = getComputedStyle(event.currentTarget).direction === 'rtl';
                     const ratio = (rtl ? rect.right - event.clientX : event.clientX - rect.left) / rect.width;
                     this.player().currentTime = Math.min(1, Math.max(0, ratio)) * this.total;
                 },
                 clock(seconds) {
                     const s = Math.floor(seconds || 0), h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), sec = String(s % 60).padStart(2, '0');
                     return h ? h + ':' + String(m).padStart(2, '0') + ':' + sec : m + ':' + sec;
                 },
                 destroy() { this.$root._shAudio?.pause() },
             }">

            @php($showQaris = $qari === null && ! $allQaris && trim($search) === '')
            @php($pickedPerQari = $pickedRows->countBy('qari_id'))

            @if($showQaris)
                {{-- Qari cards: choose a qari to see their recitations --}}
                @php($qariCards = $this->pickQaris)
                @if($qariCards->isEmpty())
                    <div class="cb-empty">
                        <i class="{{ \App\Livewire\Admin\Shorts::STAGE_ICONS['pick'] }}"></i>
                        <p>{{ __('No recitation is long enough for a short yet.') }}</p>
                    </div>
                @else
                    <div class="lv-pick-intro">
                        <span>{{ trans_choice('{1} One recitation|[2,*] :count recitations', $qariCards->sum('pickable_count')) }} · {{ trans_choice('{0} every one has a short|{1} one without a short|[2,*] :count without a short', $qariCards->sum('fresh_count')) }}</span>
                        <button type="button" class="btn btn-ghost btn-sm" wire:click="suggestPicks" wire:loading.attr="disabled" wire:target="suggestPicks"
                                title="{{ __('Picks :count recitations for a week of shorts, favouring the qaris and surahs least present in the queue.', ['count' => \App\Livewire\Admin\Shorts::weekOfShorts()]) }}">
                            <i class="fas fa-shuffle"></i> {{ __('Suggest a varied week') }}
                        </button>
                    </div>
                    <div class="lv-qcards" wire:loading.class="is-loading" wire:target="qari,showAllQaris">
                        @foreach($qariCards as $card)
                            <button type="button" class="lv-qcard" wire:key="sh-qcard-{{ $card->id }}" wire:click="$set('qari', {{ $card->id }})">
                                <span class="lv-qcard-photo">
                                    <img src="{{ $card->image_url }}" alt="" loading="lazy">
                                    @if($pickedPerQari->get($card->id))
                                        <span class="lv-qcard-picked"><i class="fas fa-check"></i> {{ $pickedPerQari->get($card->id) }}</span>
                                    @endif
                                </span>
                                <span class="lv-qcard-body">
                                    <span class="lv-qcard-name">{{ $card->name }}</span>
                                    <span class="lv-qcard-stats">
                                        <span><strong>{{ $card->pickable_count }}</strong> {{ __('recitations') }}</span>
                                        @if($card->fresh_count > 0)
                                            <span class="is-fresh"><strong>{{ $card->fresh_count }}</strong> {{ __('without a short') }}</span>
                                        @endif
                                        @if($card->queued_count > 0)
                                            <span class="is-queued"><i class="fas fa-mobile-screen"></i> {{ trans_choice('{1} One on its way out|[2,*] :count on their way out', $card->queued_count) }}</span>
                                        @endif
                                    </span>
                                </span>
                            </button>
                        @endforeach
                        <button type="button" class="lv-qcard lv-qcard--all" wire:key="sh-qcard-all" wire:click="showAllQaris">
                            <span class="lv-qcard-photo"><i class="fas fa-users"></i></span>
                            <span class="lv-qcard-body">
                                <span class="lv-qcard-name">{{ __('All qaris') }}</span>
                                <span class="lv-qcard-stats"><span><strong>{{ $qariCards->sum('pickable_count') }}</strong> {{ __('recitations') }}</span></span>
                            </span>
                        </button>
                    </div>
                @endif
            @else
            {{-- One qari's recitations, every qari's, or a search --}}
            @php($current = $qari !== null ? $this->pickQaris->firstWhere('id', $qari) : null)
            <div class="lv-qhead">
                <button type="button" class="lv-back" wire:click="backToQaris" aria-label="{{ __('Back to the qaris') }}">
                    <i class="fas fa-arrow-left"></i> {{ __('Qaris') }}
                </button>
                @if($current)
                    <img src="{{ $current->image_url }}" alt="">
                    <strong>{{ $current->name }}</strong>
                    @if($current->queued_count > 0)
                        <span class="lv-qhead-queued"><i class="fas fa-mobile-screen"></i> {{ trans_choice('{1} One on its way out|[2,*] :count on their way out', $current->queued_count) }}</span>
                    @endif
                @else
                    <strong>{{ trim($search) !== '' ? __('Search results') : __('All qaris') }}</strong>
                @endif
            </div>

            <div class="lv-pick" wire:loading.class="is-loading" wire:target="selectStage,search,qari,sort,backToQaris">
                <div class="lv-pick-head">
                    @if($rows->isNotEmpty())
                        <label class="lv-pick-all">
                            <input type="checkbox" class="lv-check" wire:click="togglePickAll"
                                   x-effect="$wire.limit; const ids = boxes().map(box => Number(box.value)); const on = ids.filter(id => pickedIds().includes(id)).length; $el.checked = ids.length > 0 && on === ids.length; $el.indeterminate = on > 0 && on < ids.length"
                                   aria-label="{{ __('Pick all shown') }}">
                            <span>{{ trans_choice('{1} One recitation|[2,*] :count recitations', $this->counts['pick']) }}</span>
                        </label>
                    @else
                        <span class="lv-pick-all">{{ __('No recitations') }}</span>
                    @endif
                    <div class="lv-pick-tools">
                        <button type="button" class="btn btn-ghost btn-sm" wire:click="suggestPicks" wire:loading.attr="disabled" wire:target="suggestPicks"
                                title="{{ __('Picks :count recitations for a week of shorts, favouring the qaris and surahs least present in the queue.', ['count' => \App\Livewire\Admin\Shorts::weekOfShorts()]) }}">
                            <i class="fas fa-shuffle"></i> {{ __('Suggest a varied week') }}
                        </button>
                        <label class="lv-sort">
                            <i class="fas fa-arrow-down-wide-short" aria-hidden="true"></i>
                            <x-select wire:model.live="sort" aria-label="{{ __('Sort') }}">
                                @foreach(\App\Livewire\Admin\Shorts::SORTS as $key)
                                    <option value="{{ $key }}" wire:key="sh-sort-{{ $key }}">{{ \App\Livewire\Admin\Shorts::sortName($key) }}</option>
                                @endforeach
                            </x-select>
                        </label>
                    </div>
                </div>

                @if($rows->isEmpty())
                    <div class="lv-pick-empty">
                        @if(trim($search) !== '')
                            <i class="fas fa-magnifying-glass"></i>
                            <p>{{ __('No recitation matches.') }}</p>
                            <button type="button" class="btn btn-ghost btn-sm" wire:click="$set('search', '')">
                                <i class="fas fa-xmark"></i> {{ __('Clear search') }}
                            </button>
                        @else
                            <i class="{{ \App\Livewire\Admin\Shorts::STAGE_ICONS['pick'] }}"></i>
                            <p>{{ __('This qari has no recitation long enough for a short.') }}</p>
                            <button type="button" class="btn btn-ghost btn-sm" wire:click="backToQaris">
                                <i class="fas fa-users"></i> {{ __('Back to the qaris') }}
                            </button>
                        @endif
                    </div>
                @endif

                @foreach($rows as $tilawa)
                    <div class="lv-row" wire:key="sh-pick-{{ $tilawa->id }}" :class="playing === {{ $tilawa->id }} && 'is-playing'">
                        <input type="checkbox" id="sh-pick-{{ $tilawa->id }}" value="{{ $tilawa->id }}" class="lv-check"
                               @checked(in_array($tilawa->id, $pickedIds, true))
                               :checked="pickedIds().includes({{ $tilawa->id }})"
                               @click="toggle($event, {{ $tilawa->id }})"
                               aria-label="{{ __('Pick') }}: {{ $tilawa->title_ar }}">

                        <button type="button" class="lv-play" @click="listen({{ $tilawa->id }}, @js($tilawa->audio_src))"
                                :aria-label="playing === {{ $tilawa->id }} && ! paused ? @js(__('Pause')) : @js(__('Listen'))">
                            <img src="{{ $tilawa->cover_url }}" alt="" loading="lazy">
                            <i class="fas" :class="playing === {{ $tilawa->id }} && ! paused ? 'fa-pause' : 'fa-play'"></i>
                        </button>

                        <label for="sh-pick-{{ $tilawa->id }}" class="lv-row-label">
                            <span class="lv-row-main">
                                <span class="lv-row-title">{{ $tilawa->title_ar }}</span>
                                <span class="cb-meta">
                                    @if($qari === null && $tilawa->qari)
                                        <span class="lv-row-qari-inline">{{ $tilawa->qari->name }}</span>
                                    @endif
                                    @if($tilawa->clips_count > 0)
                                        <span><i class="fas fa-mobile-screen"></i> {{ trans_choice('{1} One short|[2,*] :count shorts', $tilawa->clips_count) }}</span>
                                    @else
                                        <span class="sh-fresh"><i class="fas fa-seedling"></i> {{ __('No short yet') }}</span>
                                    @endif
                                    @if($tilawa->plays_count > 0)
                                        <span><i class="fas fa-headphones"></i> {{ trans_choice('{1} One play|[2,*] :count plays', $tilawa->plays_count) }}</span>
                                    @endif
                                    <span>{{ $tilawa->created_at?->diffForHumans() }}</span>
                                </span>
                                <span class="lv-listen" x-show="playing === {{ $tilawa->id }}" x-cloak @click.prevent>
                                    <span class="lv-listen-bar" @click="seek($event)"><span class="lv-listen-fill" :style="'width:' + (total ? current / total * 100 : 0) + '%'"></span></span>
                                    <span class="lv-listen-time" x-text="clock(current) + ' / ' + clock(total)"></span>
                                </span>
                            </span>
                            @if($qari === null)
                                <span class="lv-row-qari">{{ $tilawa->qari?->name }}</span>
                            @endif
                            <span class="lv-row-dur">{{ $tilawa->duration ? $tilawa->formatted_duration : '' }}</span>
                        </label>

                        <div class="lv-row-actions">
                            <button type="button" class="btn btn-ghost btn-sm" wire:click="editShort({{ $tilawa->id }})" wire:loading.attr="disabled" wire:target="editShort({{ $tilawa->id }})">
                                <i class="fas fa-scissors"></i> {{ __('Edit a short') }}
                            </button>
                            <button type="button" class="btn-icon" wire:click="makeShort({{ $tilawa->id }})" wire:loading.attr="disabled" wire:target="makeShort({{ $tilawa->id }})"
                                    title="{{ __('Make one automatically') }}" aria-label="{{ __('Make one automatically') }}: {{ $tilawa->title_ar }}">
                                <i class="fas fa-wand-magic-sparkles"></i>
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>

            @if($this->pickList->count() > $limit)
                <div class="cb-more" wire:intersect.margin.300px="loadMore">
                    <button type="button" class="btn btn-ghost" wire:click="loadMore" wire:loading.attr="disabled" wire:target="loadMore">
                        <i class="fas fa-angles-down"></i> {{ __('Show more') }}
                    </button>
                </div>
            @endif

            @endif

            {{-- Picked: stays in view while scrolling and across qaris --}}
            @if($pickedRows->isNotEmpty())
                <div class="lv-dock" wire:key="sh-dock" x-data="{ open: false }" @keydown.escape="open = false">
                    <div class="lv-dock-tray" x-show="open" x-transition.opacity x-cloak>
                        <ul>
                            @foreach($pickedRows as $one)
                                <li wire:key="sh-dock-{{ $one->id }}">
                                    <img src="{{ $one->cover_url }}" alt="" loading="lazy">
                                    <span class="lv-dock-title">{{ $one->title_ar }}</span>
                                    <span class="lv-dock-qari">{{ $one->qari?->name }}</span>
                                    <span class="lv-dock-dur">{{ $one->duration ? $one->formatted_duration : '' }}</span>
                                    <button type="button" class="btn-icon" wire:click="unpick({{ $one->id }})" aria-label="{{ __('Remove') }}: {{ $one->title_ar }}"><i class="fas fa-xmark"></i></button>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="lv-dock-bar">
                        <button type="button" class="lv-dock-sum" @click="open = ! open" :aria-expanded="open ? 'true' : 'false'">
                            <span class="lv-dock-faces">
                                @foreach($pickedRows->pluck('qari')->filter()->unique('id')->take(4) as $face)
                                    <img src="{{ $face->image_url }}" alt="" wire:key="sh-face-{{ $face->id }}">
                                @endforeach
                            </span>
                            <span><strong>{{ $pickedRows->count() }}</strong> {{ __('picked') }}</span>
                            <i class="fas fa-chevron-up lv-dock-caret" :class="open && 'is-open'"></i>
                        </button>
                        <button type="button" class="lv-dock-clear" wire:click="clearPicked">{{ __('Clear') }}</button>
                        <div class="lv-dock-end">
                            <button type="button" class="btn btn-ghost btn-sm" wire:click="makePicked" wire:loading.attr="disabled" wire:target="makePicked"
                                    title="{{ __('Make them automatically') }}">
                                <i class="fas fa-wand-magic-sparkles"></i> {{ __('Automatically') }}
                            </button>
                            <button type="button" class="btn btn-primary btn-sm" wire:click="editPicked" wire:loading.attr="disabled" wire:target="editPicked">
                                <i class="fas fa-scissors"></i> {{ trans_choice('{1} Edit one short|[2,*] Edit :count shorts one by one', $pickedRows->count()) }}
                            </button>
                        </div>
                    </div>
                </div>
            @endif
        </div>

    {{-- Every other stage: a card per short --}}
    @else
        @php($visible = $this->items->take($limit))
        @if($visible->isEmpty())
            <div class="cb-empty">
                <i class="{{ \App\Livewire\Admin\Shorts::STAGE_ICONS[$stage] }}"></i>
                <p>{{ __('Nothing here right now.') }}</p>
                @if($stage === 'make' || $stage === 'review')
                    <button type="button" class="btn btn-ghost btn-sm" wire:click="selectStage('pick')">
                        <i class="{{ \App\Livewire\Admin\Shorts::STAGE_ICONS['pick'] }}"></i> {{ __('Pick recitations for shorts') }}
                    </button>
                @endif
            </div>
        @else
            <div class="cb-grid" wire:loading.class="is-loading" wire:target="selectStage,search,qari,toggleMissing">
                @foreach($visible as $item)
                    @php($clip = $item->subject)
                    @php($makeState = $stage === 'make' ? \App\Livewire\Admin\Shorts::makeState($clip) : null)
                    @php($length = (int) ($clip->duration ?: $clip->clip_duration))
                    <article wire:key="sh-card-{{ $item->id }}" class="cb-card cb-card--short sh-card {{ $openId === $item->id ? 'is-open' : '' }} {{ $makeState ? 'is-'.$makeState : '' }}">
                        <div class="lv-thumb-wrap">
                            <button type="button" class="cb-thumb" wire:click="{{ $stage === 'review' ? 'openPlayer('.$item->id.')' : 'open('.$item->id.')' }}"
                                    aria-label="{{ $stage === 'review' ? __('Watch') : __('Open') }}: {{ $clip->caption_ar ?: $item->title }}">
                                @if($clip->poster_url)
                                    <img src="{{ $clip->poster_url }}" alt="" loading="lazy">
                                @elseif($item->qari?->image_url)
                                    <img src="{{ $item->qari->image_url }}" alt="" loading="lazy" class="sh-thumb-photo">
                                @else
                                    <span class="cb-thumb-ph"><i class="{{ \App\Models\ContentItem::TYPE_ICONS['short'] }}"></i></span>
                                @endif
                                @if($stage === 'review')
                                    <span class="sh-play" aria-hidden="true"><i class="fas fa-play"></i></span>
                                @elseif($makeState)
                                    <span class="sh-veil" aria-hidden="true">
                                        <i class="fas {{ match ($makeState) { 'failed', 'stuck' => 'fa-triangle-exclamation', 'waiting' => 'fa-hourglass-half', 'draft' => 'fa-pen-ruler', default => 'fa-spinner fa-spin' } }}"></i>
                                    </span>
                                @endif
                                @if($length > 0)
                                    <span class="cb-dur">{{ \App\Livewire\Admin\Shorts::clock($length) }}</span>
                                @endif
                            </button>
                            @if($stage === 'review')
                                <label class="lv-select" title="{{ __('Select') }}">
                                    <input type="checkbox" wire:model="selected" value="{{ $item->id }}" class="lv-check" aria-label="{{ __('Select') }}: {{ $clip->caption_ar ?: $item->title }}">
                                </label>
                            @endif
                        </div>

                        <div class="cb-body">
                            <h3 class="cb-title" title="{{ $item->title }}">{{ $clip->caption_ar ?: ($item->title ?: __('Untitled')) }}</h3>
                            <div class="cb-meta">
                                @if($clip->caption_ar && $item->title)
                                    <span class="sh-meta-title">{{ $item->title }}</span>
                                @elseif($item->qari)
                                    <span>{{ $item->qari->name }}</span>
                                @endif
                                @if($item->stage_changed_at)<span>{{ $item->stage_changed_at->diffForHumans() }}</span>@endif
                            </div>

                            @if($makeState)
                                <div class="lv-state {{ in_array($makeState, ['failed', 'stuck'], true) ? 'is-failed' : (in_array($makeState, ['finding', 'timing', 'rendering'], true) ? 'is-rendering' : '') }}">
                                    @switch($makeState)
                                        @case('draft') <i class="fas fa-pen-ruler"></i> {{ __('Draft in the editor') }} @break
                                        @case('failed') <i class="fas fa-triangle-exclamation"></i> {{ __('Failed') }} @break
                                        @case('stuck') <i class="fas fa-triangle-exclamation"></i> {{ __('Stuck. Retry or remove it.') }} @break
                                        @case('finding') <i class="fas fa-spinner fa-spin"></i> {{ __('Finding a clean passage') }} @break
                                        @case('timing') <i class="fas fa-spinner fa-spin"></i> {{ __('Timing the words') }} @break
                                        @case('rendering') <i class="fas fa-spinner fa-spin"></i> {{ __('Rendering') }} @break
                                        @default <i class="far fa-clock"></i> {{ __('Waiting in the queue') }}
                                    @endswitch
                                </div>
                                @if($makeState === 'failed' && $clip->error)
                                    <p class="sh-error" title="{{ $clip->error }}">{{ \Illuminate\Support\Str::limit($clip->error, 90) }}</p>
                                @endif
                            @elseif($stage === 'ready')
                                @php($slot = $this->plannedSlots->get($item->id))
                                @if($slot)
                                    <div class="lv-slot">
                                        <i class="far fa-clock"></i>
                                        {{ $desk->dayLabel($slot) }} · {{ $slot->translatedFormat('j M') }} · {{ $slot->translatedFormat('g:i A') }}
                                    </div>
                                @endif
                            @elseif($stage === 'scheduled')
                                @php($goesOut = $item->deliveries->map->goesOutAt()->filter()->min())
                                @if($goesOut)
                                    <div class="lv-slot"><i class="far fa-clock"></i> {{ $goesOut->timezone($timezone)->translatedFormat('D j M · g:i A') }}</div>
                                @endif
                            @endif

                            @if(in_array($stage, ['ready', 'scheduled', 'live'], true))
                                <div class="cb-channels">
                                    @foreach($this->channels as $channel)
                                        <span class="cb-chip is-{{ $item->channelState($channel->key) }}" title="{{ $channel->name }}" wire:key="sh-chip-{{ $item->id }}-{{ $channel->key }}">
                                            <i class="{{ $channel->icon() }}"></i>
                                        </span>
                                    @endforeach
                                    @if($stage === 'live')
                                        @php($missingOn = $desk->missingChannels($item))
                                        @if($missingOn->isNotEmpty())
                                            <span class="lv-missing"><i class="fas fa-triangle-exclamation"></i> {{ __('Not on :channels', ['channels' => $this->channels->whereIn('key', $missingOn)->pluck('name')->join('، ')]) }}</span>
                                        @endif
                                    @endif
                                </div>
                            @endif
                        </div>

                        <div class="cb-actions">
                            @switch($stage)
                                @case('make')
                                    @if($makeState === 'draft')
                                        <a href="{{ route('admin.make.shorts.edit', $clip) }}" class="btn btn-primary btn-sm">
                                            <i class="fas fa-pen-ruler"></i> {{ __('Continue editing') }}
                                        </a>
                                    @elseif(\App\Livewire\Admin\Shorts::canRetry($clip))
                                        <button type="button" class="btn btn-primary btn-sm" wire:click="retry({{ $item->id }})" wire:loading.attr="disabled" wire:target="retry({{ $item->id }})">
                                            <i class="fas fa-rotate-right"></i> {{ __('Retry') }}
                                        </button>
                                    @else
                                        <button type="button" class="btn btn-ghost btn-sm" wire:click="open({{ $item->id }})">
                                            <i class="fas fa-up-right-and-down-left-from-center"></i> {{ __('Open') }}
                                        </button>
                                    @endif
                                    @php($removeLabel = $clip->isBusy() ? __('Cancel') : __('Remove'))
                                    <button type="button" class="btn-icon" wire:click="removeShort({{ $item->id }})" wire:loading.attr="disabled" wire:target="removeShort({{ $item->id }})"
                                            title="{{ $removeLabel }}" aria-label="{{ $removeLabel }}"><i class="fas fa-xmark"></i></button>
                                    @break
                                @case('review')
                                    <button type="button" class="btn btn-primary btn-sm" wire:click="approve({{ $item->id }})" wire:loading.attr="disabled" wire:target="approve({{ $item->id }})">
                                        <i class="fas fa-check"></i> {{ __('Approve') }}
                                    </button>
                                    @if($clip->usesStillLook() && $clip->tilawa_id)
                                        <a href="{{ route('admin.make.shorts.edit', $clip) }}" class="btn-icon" title="{{ __('Edit in the editor') }}" aria-label="{{ __('Edit in the editor') }}"><i class="fas fa-pen-ruler"></i></a>
                                    @endif
                                    @if($clip->isAuto())
                                        <button type="button" class="btn-icon" wire:click="anotherPassage({{ $item->id }})" wire:loading.attr="disabled" wire:target="anotherPassage({{ $item->id }})"
                                                title="{{ __('Another passage') }}" aria-label="{{ __('Another passage') }}"><i class="fas fa-shuffle"></i></button>
                                    @endif
                                    <button type="button" class="btn-icon cb-danger" wire:click="confirmDiscard({{ $item->id }})" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fas fa-trash-can"></i></button>
                                    @break
                                @case('ready')
                                    <button type="button" class="btn btn-primary btn-sm" wire:click="open({{ $item->id }})">
                                        <i class="fas fa-paper-plane"></i> {{ __('Post') }}
                                    </button>
                                    <button type="button" class="btn-icon" wire:click="backToReview({{ $item->id }})" wire:loading.attr="disabled" wire:target="backToReview({{ $item->id }})" title="{{ __('Back to Review') }}" aria-label="{{ __('Back to Review') }}"><i class="fas fa-rotate-left"></i></button>
                                    @break
                                @default
                                    <button type="button" class="btn btn-ghost btn-sm" wire:click="open({{ $item->id }})">
                                        <i class="fas fa-up-right-and-down-left-from-center"></i> {{ __('Open') }}
                                    </button>
                                    @if($this->deletableChannels($item)->isNotEmpty())
                                        <button type="button" class="btn-icon cb-danger" wire:click="confirmChannelDelete({{ $item->id }})" title="{{ __('Delete from the channel') }}" aria-label="{{ __('Delete from the channel') }}"><i class="fas fa-trash-can"></i></button>
                                    @endif
                            @endswitch
                            @if($clip->tilawa_id)
                                <a href="{{ route('admin.recitations.show', $clip->tilawa_id) }}" class="btn-icon" title="{{ __('Recitation tree') }}" aria-label="{{ __('Recitation tree') }}"><i class="fas fa-sitemap"></i></a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            @if($this->items->count() > $limit)
                <div class="cb-more">
                    <button type="button" class="btn btn-ghost" wire:click="loadMore" wire:loading.attr="disabled" wire:target="loadMore">
                        <i class="fas fa-angles-down"></i> {{ __('Show more') }}
                    </button>
                </div>
            @endif
        @endif
    @endif

    {{-- Side panel: everything about one short --}}
    @if($this->openItem)
        @php($item = $this->openItem)
        @php($clip = $item->subject)
        @php($tilawa = $clip->tilawa)
        @php($panelStage = $item->stage === 'failed' ? 'make' : $item->stage)
        @php($cues = collect($clip->subtitles['cues'] ?? []))
        @php($surah = $clip->subtitles['surah'] ?? $tilawa?->surah_number)
        <div class="cb-panel-backdrop" wire:click="close" x-data @keydown.escape.window="$wire.close()"></div>
        <aside class="cb-panel lv-panel sh-panel" role="dialog" aria-modal="true" aria-labelledby="sh-panel-title" wire:key="sh-panel-{{ $item->id }}"
               x-data="{ copied: null, copy(text, key) { const done = () => { this.copied = key; setTimeout(() => { if (this.copied === key) this.copied = null }, 1800) }; if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done) } else { const area = document.createElement('textarea'); area.value = text; area.style.position = 'fixed'; area.style.opacity = '0'; document.body.appendChild(area); area.select(); document.execCommand('copy'); area.remove(); done() } } }">
            <header class="cb-panel-head">
                <span class="cb-pill cb-pill--{{ $item->stage }}">
                    <i class="{{ \App\Livewire\Admin\Shorts::STAGE_ICONS[$panelStage] }}"></i>
                    {{ $item->stage === 'failed' ? __('Failed') : \App\Livewire\Admin\Shorts::stageName($panelStage) }}
                </span>
                <h2 id="sh-panel-title">{{ $clip->caption_ar ?: ($item->title ?: __('Untitled')) }}</h2>
                <button type="button" class="btn-icon" wire:click="close" aria-label="{{ __('Close') }}"><i class="fas fa-xmark"></i></button>
            </header>

            <div class="cb-panel-body">
                @if($panelStage === 'make')
                    {{-- Make: where the short is on its way --}}
                    @php($state = \App\Livewire\Admin\Shorts::makeState($clip))
                    @if(in_array($state, ['failed', 'stuck'], true))
                        <div class="alert alert-error">
                            {{ $state === 'stuck' ? __('Stuck. Retry or remove it.') : \Illuminate\Support\Str::limit($clip->error ?: __('The render failed'), 400) }}
                        </div>
                    @elseif($state === 'draft')
                        <section class="lv-progress">
                            <h3><i class="fas fa-pen-ruler"></i> {{ __('Draft in the editor') }}</h3>
                        </section>
                    @else
                        @php($steps = $clip->isAuto() ? ['waiting', 'finding', 'rendering'] : ($clip->template === 'still' ? ['waiting', 'timing', 'rendering'] : ['waiting', 'rendering']))
                        @php($currentStep = array_search($state, $steps, true))
                        <section class="lv-progress" aria-live="polite">
                            <h3><i class="fas {{ $state === 'waiting' ? 'fa-hourglass-half' : 'fa-spinner fa-spin' }}"></i> {{ $state === 'waiting' ? __('Waiting in the queue') : __('Being made') }}</h3>
                            <ol>
                                @foreach($steps as $index => $key)
                                    <li class="{{ $index < $currentStep ? 'is-done' : ($index === $currentStep ? 'is-current' : '') }}" wire:key="sh-step-{{ $key }}">
                                        <i class="fas {{ $index < $currentStep ? 'fa-check' : ($index === $currentStep ? 'fa-circle-notch fa-spin' : 'fa-circle') }}"></i>
                                        @switch($key)
                                            @case('waiting') {{ __('Waiting in the queue') }} @break
                                            @case('finding') {{ __('Finding a clean passage') }} @break
                                            @case('timing') {{ __('Timing the words') }} @break
                                            @default {{ __('Rendering') }}
                                        @endswitch
                                    </li>
                                @endforeach
                            </ol>
                        </section>
                    @endif
                    <div class="cb-panel-moves">
                        @if(\App\Livewire\Admin\Shorts::canRetry($clip))
                            <button type="button" class="btn btn-primary" wire:click="retry({{ $item->id }})" wire:loading.attr="disabled" wire:target="retry">
                                <i class="fas fa-rotate-right"></i> {{ __('Retry') }}
                            </button>
                        @endif
                        @if($tilawa && $clip->usesStillLook() && ($clip->isDraft() || $clip->status === 'failed'))
                            <a href="{{ route('admin.make.shorts.edit', $clip) }}" class="btn {{ $clip->isDraft() ? 'btn-primary' : 'btn-ghost' }}"><i class="fas fa-pen-ruler"></i> {{ $clip->isDraft() ? __('Continue editing') : __('Edit in the editor') }}</a>
                        @elseif($tilawa)
                            <button type="button" class="btn btn-ghost" wire:click="editShort({{ $tilawa->id }})"><i class="fas fa-scissors"></i> {{ __('Edit a short') }}</button>
                        @endif
                        <button type="button" class="btn btn-ghost cb-danger" wire:click="removeShort({{ $item->id }})" wire:loading.attr="disabled" wire:target="removeShort">
                            <i class="fas fa-xmark"></i> {{ $clip->isBusy() ? __('Cancel') : __('Remove') }}
                        </button>
                    </div>
                @else
                    @if($clip->output_url)
                        <div class="cb-preview cb-preview--short" wire:ignore wire:key="sh-panel-video-{{ $item->id }}">
                            <video src="{{ $clip->output_url }}" poster="{{ $clip->poster_url }}" controls playsinline preload="metadata"></video>
                        </div>
                    @endif

                    @if($item->stage === 'review')
                        {{-- Review: keep it, cut another or drop it --}}
                        <div class="cb-panel-moves">
                            <button type="button" class="btn btn-primary" wire:click="approve({{ $item->id }})" wire:loading.attr="disabled" wire:target="approve">
                                <i class="fas fa-check"></i> {{ __('Approve') }}
                            </button>
                            @if($clip->usesStillLook() && $tilawa)
                                <a href="{{ route('admin.make.shorts.edit', $clip) }}" class="btn btn-ghost"><i class="fas fa-pen-ruler"></i> {{ __('Edit') }}</a>
                            @endif
                            @if($clip->isAuto())
                                <button type="button" class="btn btn-ghost" wire:click="anotherPassage({{ $item->id }})" wire:loading.attr="disabled" wire:target="anotherPassage">
                                    <i class="fas fa-shuffle"></i> {{ __('Another passage') }}
                                </button>
                            @endif
                            <button type="button" class="btn btn-ghost cb-danger" wire:click="confirmDiscard({{ $item->id }})">
                                <i class="fas fa-trash-can"></i> {{ __('Delete') }}
                            </button>
                        </div>
                    @else
                        {{-- Approved: post it, then follow it --}}
                        @php($slot = $this->plannedSlots->get($item->id))
                        @php($slotShown = $slot && $item->stage === 'ready' && ! $item->isBeingSent())
                        @if($slotShown)
                            @include('livewire.admin.partials.slot-box')
                        @endif

                        @php($filePath = $desk->videoPath($clip))
                        @if($filePath)
                            <div class="lv-files">
                                <a href="{{ route('admin.clips.download', $clip) }}" class="btn btn-ghost btn-sm"><i class="fas fa-download"></i> {{ __('Download video') }}</a>
                                @if(PHP_OS_FAMILY !== 'Linux')
                                    <button type="button" class="btn btn-ghost btn-sm" wire:click.renderless="revealVideo({{ $item->id }})"><i class="fas fa-folder-open"></i> {{ __('Show in folder') }}</button>
                                @endif
                                <button type="button" class="btn btn-ghost btn-sm" @click="copy(@js($filePath), 'path')">
                                    <i class="fas" :class="copied === 'path' ? 'fa-check' : 'fa-copy'"></i>
                                    <span x-text="copied === 'path' ? @js(__('Path copied')) : @js(__('Copy file path'))"></span>
                                </button>
                            </div>
                        @endif

                        @php($copy = $desk->copy($clip))
                        @php($channelKeys = $this->channels->pluck('key')->all())
                        <section class="lv-copy" aria-labelledby="sh-copy-title">
                            <h3 id="sh-copy-title" class="lv-section-title"><i class="fas fa-align-right"></i> {{ __('Texts to paste') }}</h3>
                            @foreach(array_filter([
                                'yt-title' => in_array('youtube', $channelKeys, true) ? ['fa-brands fa-youtube', __('YouTube title'), $copy['youtube_title']] : null,
                                'yt-description' => in_array('youtube', $channelKeys, true) ? ['fa-brands fa-youtube', __('YouTube description'), $copy['youtube_description']] : null,
                                'tt-caption' => in_array('tiktok', $channelKeys, true) ? ['fa-brands fa-tiktok', __('TikTok caption'), $copy['tiktok_caption']] : null,
                                'fb-text' => in_array('facebook', $channelKeys, true) ? ['fa-brands fa-facebook', __('Facebook reel text'), $copy['facebook_text']] : null,
                            ]) as $key => [$icon, $label, $text])
                                <div class="lv-copy-field" wire:key="sh-copy-{{ $key }}">
                                    <div class="lv-copy-head">
                                        <span><i class="{{ $icon }}"></i> {{ $label }}</span>
                                        <button type="button" class="sharing-copy-btn" :class="copied === '{{ $key }}' && 'is-copied'" @click="copy(@js($text), '{{ $key }}')">
                                            <i class="fas" :class="copied === '{{ $key }}' ? 'fa-check' : 'fa-copy'"></i>
                                            <span x-text="copied === '{{ $key }}' ? @js(__('Copied')) : @js(__('Copy'))"></span>
                                        </button>
                                    </div>
                                    <div class="lv-copy-text" dir="auto">{{ $text }}</div>
                                </div>
                            @endforeach
                        </section>

                        @php($uploadLinks = $desk->uploadLinks())
                        <section class="cb-deliveries" aria-labelledby="sh-channels-title">
                            <h3 id="sh-channels-title">{{ __('Channels') }}</h3>
                            @forelse($this->channels as $channel)
                                @php($delivery = $item->deliveryTo($channel->key))
                                @php($channelState = $item->channelState($channel->key))
                                <div class="cb-ch is-{{ $channelState }}" wire:key="sh-ch-{{ $item->id }}-{{ $channel->key }}">
                                    <div class="cb-ch-head">
                                        <i class="{{ $channel->icon() }}"></i>
                                        <strong>{{ $channel->name }}</strong>
                                        <span class="cb-ch-state">
                                            @switch($channelState)
                                                @case('live') {{ __('Published') }} @break
                                                @case('scheduled') {{ __('Scheduled on the platform') }} @break
                                                @case('failed') {{ __('Failed') }} @break
                                                @default {{ __('Not posted') }}
                                            @endswitch
                                        </span>
                                    </div>

                                    @if($delivery?->isPosted())
                                        @if($delivery->goesOutAt())
                                            <div class="cb-ch-when"><i class="far fa-clock"></i> {{ $delivery->goesOutAt()->timezone($timezone)->translatedFormat('D j M, g:i A') }}</div>
                                        @endif
                                        <div class="cb-ch-row">
                                            @if($delivery->external_url)
                                                <a href="{{ $delivery->external_url }}" target="_blank" rel="noopener" class="cb-ch-link"><i class="fas fa-arrow-up-right-from-square"></i> {{ __('Open the post') }}</a>
                                            @else
                                                <input type="url" wire:model="links.{{ $channel->key }}" placeholder="{{ __('Paste the link') }}" class="cb-input" aria-label="{{ __('Link') }}">
                                                <button type="button" class="btn btn-ghost btn-sm" wire:click="saveLink('{{ $channel->key }}')">{{ __('Save') }}</button>
                                            @endif
                                            @if($delivery->isDeletable())
                                                <button type="button" class="btn btn-ghost btn-sm cb-danger" wire:click="confirmChannelDelete({{ $item->id }}, '{{ $channel->key }}')">
                                                    <i class="fas fa-trash-can"></i> {{ __('Delete from :channel', ['channel' => $channel->label()]) }}
                                                </button>
                                            @endif
                                            @unless($delivery->isSentByApp())
                                                <button type="button" class="btn-icon" wire:click="unmarkPosted('{{ $channel->key }}')" title="{{ __('Undo') }}" aria-label="{{ __('Undo') }}"><i class="fas fa-rotate-left"></i></button>
                                            @endunless
                                        </div>
                                        @error("links.{$channel->key}")<p class="cb-err">{{ $message }}</p>@enderror
                                    @elseif($delivery?->isBeingSent())
                                        <p class="cb-ch-note">{{ __('Being uploaded now.') }}</p>
                                    @elseif($channel->auto_post && $channelState === 'idle' && ! $delivery?->isStopped() && in_array($item->stage, ['ready', 'scheduled'], true))
                                        <p class="cb-ch-note">{{ __('Goes out by itself.') }}</p>
                                        @if(! $slotShown && $this->canPostNow($item, $channel))
                                            <button type="button" class="btn btn-primary btn-sm" wire:click="confirmPostNow({{ $item->id }}, '{{ $channel->key }}')">
                                                <i class="fas fa-paper-plane"></i> {{ __('Post now on :channel', ['channel' => $channel->label()]) }}
                                            </button>
                                        @endif
                                    @else
                                        @if($channelState === 'failed')
                                            <p class="cb-err">{{ \Illuminate\Support\Str::limit((string) $delivery->error, 400) }}</p>
                                            @if($channel->auto_post)
                                                <button type="button" class="btn btn-primary btn-sm" wire:click="retryDelivery('{{ $channel->key }}')" wire:loading.attr="disabled" wire:target="retryDelivery">
                                                    <i class="fas fa-rotate-right"></i> {{ __('Send it again') }}
                                                </button>
                                            @endif
                                        @endif
                                        @if(! $slotShown && $this->canPostNow($item, $channel))
                                            <button type="button" class="btn btn-primary btn-sm" wire:click="confirmPostNow({{ $item->id }}, '{{ $channel->key }}')">
                                                <i class="fas fa-paper-plane"></i> {{ __('Post now on :channel', ['channel' => $channel->label()]) }}
                                            </button>
                                        @endif
                                        @if(isset($uploadLinks[$channel->key]))
                                            <a href="{{ $uploadLinks[$channel->key] }}" target="_blank" rel="noopener" class="cb-ch-link"><i class="fas fa-arrow-up-from-bracket"></i> {{ __('Open the upload page') }}</a>
                                        @endif
                                        <div class="cb-ch-form">
                                            <input type="url" wire:model="links.{{ $channel->key }}" placeholder="{{ __('Link to the post (optional)') }}" class="cb-input" aria-label="{{ __('Link') }}">
                                            <x-date-time wire:model="times.{{ $channel->key }}" :timezone="$timezone" aria-label="{{ __('Goes live at') }}" />
                                            <div class="cb-ch-buttons">
                                                <button type="button" class="btn btn-primary btn-sm" wire:click="markPosted('{{ $channel->key }}', false)" wire:loading.attr="disabled" wire:target="markPosted">
                                                    <i class="far fa-calendar-check"></i> {{ __('Scheduled for this time') }}
                                                </button>
                                                <button type="button" class="btn btn-ghost btn-sm" wire:click="markPosted('{{ $channel->key }}', true)" wire:loading.attr="disabled" wire:target="markPosted">
                                                    <i class="fas fa-check"></i> {{ __('Posted now') }}
                                                </button>
                                            </div>
                                        </div>
                                        @error("links.{$channel->key}")<p class="cb-err">{{ $message }}</p>@enderror
                                        @error("times.{$channel->key}")<p class="cb-err">{{ $message }}</p>@enderror
                                    @endif
                                </div>
                            @empty
                                <p class="cb-ch-note">{{ __('No active channel takes this type yet.') }}</p>
                            @endforelse
                        </section>

                        @if(app(\App\Services\ContentActions::class)->canSendBack($item))
                            <div class="cb-panel-moves">
                                <button type="button" class="btn btn-ghost" wire:click="backToReview({{ $item->id }})" wire:loading.attr="disabled" wire:target="backToReview">
                                    <i class="fas fa-eye"></i> {{ __('Back to Review') }}
                                </button>
                            </div>
                        @endif
                    @endif
                @endif

                @if($cues->isNotEmpty())
                    <section class="sh-passage" aria-labelledby="sh-passage-title">
                        <h3 id="sh-passage-title" class="lv-section-title"><i class="fas fa-book-quran"></i> {{ __('The passage') }}</h3>
                        <ol class="sh-cues">
                            @foreach($cues as $index => $cue)
                                <li wire:key="sh-cue-{{ $index }}">
                                    <span class="sh-cue-time">{{ \App\Livewire\Admin\Shorts::clock((float) ($cue['start'] ?? 0)) }}</span>
                                    <span class="sh-cue-text" dir="rtl" lang="ar">{{ $cue['text'] ?? '' }}</span>
                                </li>
                            @endforeach
                        </ol>
                    </section>
                @endif

                <dl class="cb-facts">
                    @if($item->qari)<div><dt>{{ __('Qari') }}</dt><dd>{{ $item->qari->name }}</dd></div>@endif
                    @if($surah && config('surahs.'.$surah))<div><dt>{{ __('Surah') }}</dt><dd>{{ config('surahs.'.$surah) }}</dd></div>@endif
                    @if($cues->isNotEmpty() || $clip->clip_start > 0)<div><dt>{{ __('Starts at') }}</dt><dd>{{ \App\Livewire\Admin\Shorts::clock((float) $clip->clip_start) }}</dd></div>@endif
                    @if(($clip->duration ?: $clip->clip_duration) > 0)<div><dt>{{ __('Duration') }}</dt><dd>{{ \App\Livewire\Admin\Shorts::clock((int) ($clip->duration ?: $clip->clip_duration)) }}</dd></div>@endif
                    <div><dt>{{ __('Made by') }}</dt><dd>{{ $clip->isAuto() ? __('Auto short') : __('Clip editor') }}</dd></div>
                    @if($item->approved_at)<div><dt>{{ __('Approved') }}</dt><dd>{{ $item->approved_at->diffForHumans() }}</dd></div>@endif
                    @if($tilawa && $tilawa->status === 'active')
                        <div><dt>{{ __('On the site') }}</dt><dd><a href="{{ route('tilawa.show', $tilawa) }}" target="_blank" rel="noopener">{{ __('Open the page') }}</a></dd></div>
                    @endif
                    @if($tilawa)
                        <div><dt>{{ __('Recitation') }}</dt><dd><a href="{{ route('admin.recitations.show', $tilawa) }}">{{ __('Recitation tree') }}</a></dd></div>
                    @endif
                </dl>
            </div>
        </aside>
    @endif

    {{-- Review player: watch each short and decide, one after another --}}
    @if($this->playerItem)
        @php($playing = $this->playerItem)
        @php($playingClip = $playing->subject)
        @php($position = array_search($playing->id, $this->reviewIds, true))
        @php($playingCues = collect($playingClip->subtitles['cues'] ?? []))
        <div class="sh-player" role="dialog" aria-modal="true" aria-labelledby="sh-player-title" wire:key="sh-player" data-item="{{ $playing->id }}" data-auto="{{ $playingClip->isAuto() ? '1' : '0' }}" data-edit="{{ $playingClip->usesStillLook() && $playingClip->tilawa_id ? route('admin.make.shorts.edit', $playingClip) : '' }}"
             x-data="{
                 armed: false,
                 timer: null,
                 item() { return Number($root.dataset.item) },
                 arm() {
                     if (this.armed) { clearTimeout(this.timer); this.armed = false; $wire.playerDiscard(this.item()); return }
                     this.armed = true;
                     this.timer = setTimeout(() => this.armed = false, 3000);
                 },
                 togglePlay() { const video = $root.querySelector('video'); if (video) { video.paused ? video.play() : video.pause() } },
                 key(event) {
                     if (event.target.closest('input, textarea, select, [contenteditable]') || event.ctrlKey || event.metaKey || event.altKey) return;
                     const rtl = document.documentElement.dir === 'rtl';
                     switch (event.code) {
                         case 'Escape': $wire.closePlayer(); break;
                         case 'KeyA': $wire.playerApprove(this.item()); break;
                         case 'KeyD': this.arm(); break;
                         case 'KeyR': if ($root.dataset.auto === '1') $wire.playerAnotherPassage(this.item()); break;
                         case 'KeyE': if ($root.dataset.edit) window.location.href = $root.dataset.edit; break;
                         case 'KeyN': $wire.playNext(); break;
                         case 'KeyP': $wire.playPrevious(); break;
                         case 'ArrowLeft': rtl ? $wire.playNext() : $wire.playPrevious(); break;
                         case 'ArrowRight': rtl ? $wire.playPrevious() : $wire.playNext(); break;
                         case 'Space': this.togglePlay(); break;
                         default: return;
                     }
                     event.preventDefault();
                 },
             }"
             @keydown.window="key($event)">
            <div class="sh-player-backdrop" wire:click="closePlayer"></div>
            <div class="sh-player-stage">
                <div class="sh-player-video" wire:ignore wire:key="sh-player-video-{{ $playing->id }}">
                    <video src="{{ $playingClip->output_url }}" poster="{{ $playingClip->poster_url }}" controls autoplay loop playsinline preload="auto"></video>
                </div>

                <div class="sh-player-side">
                    <div class="sh-player-top">
                        <span class="sh-player-count">{{ ($position === false ? 0 : $position) + 1 }} / {{ count($this->reviewIds) }}</span>
                        <button type="button" class="sh-player-close" wire:click="closePlayer" aria-label="{{ __('Close') }}"><i class="fas fa-xmark"></i></button>
                    </div>

                    <h2 id="sh-player-title">{{ $playingClip->caption_ar ?: ($playing->title ?: __('Untitled')) }}</h2>
                    <p class="sh-player-sub">
                        @if($playing->title && $playingClip->caption_ar)<span>{{ $playing->title }}</span>@endif
                        @if(($playingClip->duration ?: $playingClip->clip_duration) > 0)
                            <span><i class="far fa-clock"></i> {{ \App\Livewire\Admin\Shorts::clock((int) ($playingClip->duration ?: $playingClip->clip_duration)) }}</span>
                        @endif
                        @if($playingCues->isNotEmpty())
                            <span>{{ __('From :time in the recitation', ['time' => \App\Livewire\Admin\Shorts::clock((float) $playingClip->clip_start)]) }}</span>
                        @endif
                    </p>

                    @if($playingCues->isNotEmpty())
                        <ol class="sh-cues sh-cues--dark">
                            @foreach($playingCues as $index => $cue)
                                <li wire:key="sh-player-cue-{{ $playing->id }}-{{ $index }}">
                                    <span class="sh-cue-time">{{ \App\Livewire\Admin\Shorts::clock((float) ($cue['start'] ?? 0)) }}</span>
                                    <span class="sh-cue-text" dir="rtl" lang="ar">{{ $cue['text'] ?? '' }}</span>
                                </li>
                            @endforeach
                        </ol>
                    @endif

                    <div class="sh-player-moves">
                        <button type="button" class="btn btn-primary" wire:click="playerApprove({{ $playing->id }})" wire:loading.attr="disabled" wire:target="playerApprove,playerDiscard,playerAnotherPassage">
                            <i class="fas fa-check"></i> {{ __('Approve') }} <kbd>A</kbd>
                        </button>
                        @if($playingClip->usesStillLook() && $playingClip->tilawa_id)
                            <a href="{{ route('admin.make.shorts.edit', $playingClip) }}" class="btn btn-ghost">
                                <i class="fas fa-pen-ruler"></i> {{ __('Edit') }} <kbd>E</kbd>
                            </a>
                        @endif
                        @if($playingClip->isAuto())
                            <button type="button" class="btn btn-ghost" wire:click="playerAnotherPassage({{ $playing->id }})" wire:loading.attr="disabled" wire:target="playerApprove,playerDiscard,playerAnotherPassage">
                                <i class="fas fa-shuffle"></i> {{ __('Another passage') }} <kbd>R</kbd>
                            </button>
                        @endif
                        <button type="button" class="btn btn-ghost sh-discard" :class="armed && 'is-armed'" @click="arm()" wire:loading.attr="disabled" wire:target="playerApprove,playerDiscard,playerAnotherPassage">
                            <i class="fas fa-trash-can"></i>
                            <span x-text="armed ? @js(__('Press again to delete')) : @js(__('Delete'))">{{ __('Delete') }}</span>
                            <kbd>D</kbd>
                        </button>
                    </div>

                    <div class="sh-player-nav">
                        <button type="button" wire:click="playPrevious" @disabled(count($this->reviewIds) < 2)>
                            <i class="fas fa-chevron-right sh-flip"></i> {{ __('Previous') }}
                        </button>
                        <button type="button" wire:click="playNext" @disabled(count($this->reviewIds) < 2)>
                            {{ __('Next') }} <i class="fas fa-chevron-left sh-flip"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @include('livewire.admin.partials.post-now-dialog')
    @include('livewire.admin.partials.channel-delete-dialog')

    {{-- Delete confirmation — an in-page modal, never the browser's confirm() --}}
    @if($confirmingDiscardId !== null)
        <div class="modal-backdrop" wire:click.self="cancelDiscard" x-data @keydown.escape.window="$wire.cancelDiscard()">
            <div class="modal" style="max-width:480px">
                <div class="modal-title"><i class="fas fa-trash-can" style="color:var(--red)"></i> {{ __('Delete this short?') }}</div>
                <p class="cb-modal-text">{{ __('The rendered short is deleted for good. Its recitation stays in Pick, ready for another short.') }}</p>
                <div class="cb-modal-actions">
                    <button type="button" wire:click="cancelDiscard" class="btn btn-ghost">{{ __('Cancel') }}</button>
                    <button type="button" wire:click="discard" class="btn btn-danger" wire:loading.attr="disabled" wire:target="discard">
                        <i class="fas fa-trash-can"></i> {{ __('Delete') }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
