<div class="cb cb--long_video lv">
    @if($this->hasRendering || $this->isSending)
        <div wire:poll.5s class="lv-poll" aria-hidden="true"></div>
    @endif

    {{-- Stages --}}
    <div class="cb-bar">
        <nav class="cb-stages" role="tablist" aria-label="{{ __('Stages') }}">
            @foreach(\App\Livewire\Admin\LongVideos::STAGES as $key)
                <button type="button" role="tab" wire:key="lv-stage-{{ $key }}"
                        wire:click="selectStage('{{ $key }}')"
                        aria-selected="{{ $stage === $key ? 'true' : 'false' }}"
                        class="cb-stage cb-stage--{{ $key }} {{ $stage === $key ? 'is-active' : '' }}">
                    <i class="{{ \App\Livewire\Admin\LongVideos::STAGE_ICONS[$key] }}"></i>
                    <span>{{ \App\Livewire\Admin\LongVideos::stageName($key) }}</span>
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
                        <option value="{{ $q->id }}" wire:key="lv-qari-{{ $q->id }}">{{ $q->name }}</option>
                    @endforeach
                </x-select>
            @endif
        </div>
    </div>

    {{-- Stage toolbar --}}
    @if($stage === 'make' && $this->items->isNotEmpty())
        <div class="lv-toolbar">
            <span class="lv-toolbar-note" x-show="$wire.selected.length === 0">
                {{ trans_choice('{0} Every video here is rendering or rendered.|{1} One video is not rendered yet.|[2,*] :count videos are not rendered yet.', $this->notRenderedCount) }}
            </span>
            <span class="lv-picked" x-show="$wire.selected.length > 0" x-cloak><strong x-text="$wire.selected.length"></strong> {{ __('selected') }}</span>
            <div class="lv-toolbar-end">
                <button type="button" class="btn btn-primary btn-sm" wire:click="renderMany" wire:loading.attr="disabled" wire:target="renderMany"
                        x-show="$wire.selected.length > 0 || {{ $this->notRenderedCount }} > 0">
                    <i class="fas fa-clapperboard"></i>
                    <span x-show="$wire.selected.length > 0">{{ __('Render selected') }}</span>
                    <span x-show="$wire.selected.length === 0">{{ __('Render all with their card') }}</span>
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

    {{-- Pick: recitations without a long video yet --}}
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
                     if (! this.$root._lvAudio) {
                         const audio = new Audio();
                         audio.preload = 'none';
                         audio.addEventListener('timeupdate', () => this.current = audio.currentTime);
                         audio.addEventListener('loadedmetadata', () => this.total = audio.duration);
                         audio.addEventListener('play', () => this.paused = false);
                         audio.addEventListener('pause', () => this.paused = true);
                         audio.addEventListener('ended', () => this.playing = null);
                         this.$root._lvAudio = audio;
                     }
                     return this.$root._lvAudio;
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
                 destroy() { this.$root._lvAudio?.pause() },
             }">

            @php($showQaris = $qari === null && ! $allQaris && trim($search) === '')
            @php($pickedPerQari = $pickedRows->countBy('qari_id'))

            @if($showQaris)
                {{-- Qari cards: choose a qari to see their recitations --}}
                @php($qariCards = $this->pickQaris)
                @if($qariCards->isEmpty())
                    <div class="cb-empty">
                        <i class="{{ \App\Livewire\Admin\LongVideos::STAGE_ICONS['pick'] }}"></i>
                        <p>{{ __('Every recitation already has a long video.') }}</p>
                    </div>
                @else
                    <div class="lv-pick-intro">
                        <span>{{ trans_choice('{1} One recitation|[2,*] :count recitations', $qariCards->sum('pickable_count')) }}</span>
                        <button type="button" class="btn btn-ghost btn-sm" wire:click="suggestPicks" wire:loading.attr="disabled" wire:target="suggestPicks"
                                title="{{ __('Picks :count recitations, favouring the qaris and surahs least present in the queue.', ['count' => \App\Livewire\Admin\LongVideos::SUGGEST]) }}">
                            <i class="fas fa-shuffle"></i> {{ __('Suggest a varied week') }}
                        </button>
                    </div>
                    <div class="lv-qcards" wire:loading.class="is-loading" wire:target="qari,showAllQaris">
                        @foreach($qariCards as $card)
                            <button type="button" class="lv-qcard" wire:key="lv-qcard-{{ $card->id }}" wire:click="$set('qari', {{ $card->id }})">
                                <span class="lv-qcard-photo">
                                    <img src="{{ $card->image_url }}" alt="" loading="lazy">
                                    @if($pickedPerQari->get($card->id))
                                        <span class="lv-qcard-picked"><i class="fas fa-check"></i> {{ $pickedPerQari->get($card->id) }}</span>
                                    @endif
                                </span>
                                <span class="lv-qcard-body">
                                    <span class="lv-qcard-name">{{ $card->name }}</span>
                                    <span class="lv-qcard-stats">
                                        <span><strong>{{ $card->pickable_count }}</strong> {{ __('to pick') }}</span>
                                        @if($card->queued_count > 0)
                                            <span class="is-queued"><i class="fas fa-film"></i> {{ trans_choice('{1} One on its way out|[2,*] :count on their way out', $card->queued_count) }}</span>
                                        @endif
                                    </span>
                                </span>
                            </button>
                        @endforeach
                        <button type="button" class="lv-qcard lv-qcard--all" wire:key="lv-qcard-all" wire:click="showAllQaris">
                            <span class="lv-qcard-photo"><i class="fas fa-users"></i></span>
                            <span class="lv-qcard-body">
                                <span class="lv-qcard-name">{{ __('All qaris') }}</span>
                                <span class="lv-qcard-stats"><span><strong>{{ $qariCards->sum('pickable_count') }}</strong> {{ __('to pick') }}</span></span>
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
                        <span class="lv-qhead-queued"><i class="fas fa-film"></i> {{ trans_choice('{1} One on its way out|[2,*] :count on their way out', $current->queued_count) }}</span>
                    @endif
                @else
                    <strong>{{ trim($search) !== '' ? __('Search results') : __('All qaris') }}</strong>
                @endif
            </div>

            <div class="lv-pick" wire:loading.class="is-loading" wire:target="selectStage,search,qari,sort,clearFilters,backToQaris">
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
                                title="{{ __('Picks :count recitations, favouring the qaris and surahs least present in the queue.', ['count' => \App\Livewire\Admin\LongVideos::SUGGEST]) }}">
                            <i class="fas fa-shuffle"></i> {{ __('Suggest a varied week') }}
                        </button>
                        <label class="lv-sort">
                            <i class="fas fa-arrow-down-wide-short" aria-hidden="true"></i>
                            <x-select wire:model.live="sort" aria-label="{{ __('Sort') }}">
                                @foreach(\App\Livewire\Admin\LongVideos::SORTS as $key)
                                    <option value="{{ $key }}" wire:key="lv-sort-{{ $key }}">{{ \App\Livewire\Admin\LongVideos::sortName($key) }}</option>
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
                        @elseif($qari !== null)
                            <i class="{{ \App\Livewire\Admin\LongVideos::STAGE_ICONS['pick'] }}"></i>
                            <p>{{ __('Every recitation of this qari already has a long video.') }}</p>
                            <button type="button" class="btn btn-ghost btn-sm" wire:click="backToQaris">
                                <i class="fas fa-users"></i> {{ __('Back to the qaris') }}
                            </button>
                        @else
                            <i class="{{ \App\Livewire\Admin\LongVideos::STAGE_ICONS['pick'] }}"></i>
                            <p>{{ __('Every recitation already has a long video.') }}</p>
                        @endif
                    </div>
                @endif

                @foreach($rows as $tilawa)
                    <div class="lv-row" wire:key="lv-pick-{{ $tilawa->id }}" :class="playing === {{ $tilawa->id }} && 'is-playing'">
                        <input type="checkbox" id="lv-pick-{{ $tilawa->id }}" value="{{ $tilawa->id }}" class="lv-check"
                               @checked(in_array($tilawa->id, $pickedIds, true))
                               :checked="pickedIds().includes({{ $tilawa->id }})"
                               @click="toggle($event, {{ $tilawa->id }})"
                               aria-label="{{ __('Pick') }}: {{ $tilawa->title_ar }}">

                        <button type="button" class="lv-play" @click="listen({{ $tilawa->id }}, @js($tilawa->audio_src))"
                                :aria-label="playing === {{ $tilawa->id }} && ! paused ? @js(__('Pause')) : @js(__('Listen'))">
                            <img src="{{ $tilawa->cover_url }}" alt="" loading="lazy">
                            <i class="fas" :class="playing === {{ $tilawa->id }} && ! paused ? 'fa-pause' : 'fa-play'"></i>
                        </button>

                        <label for="lv-pick-{{ $tilawa->id }}" class="lv-row-label">
                            <span class="lv-row-main">
                                <span class="lv-row-title">{{ $tilawa->title_ar }}</span>
                                <span class="cb-meta">
                                    @if($qari === null && $tilawa->qari)
                                        <span class="lv-row-qari-inline">{{ $tilawa->qari->name }}</span>
                                    @endif
                                    <span>{{ $tilawa->created_at?->diffForHumans() }}</span>
                                    @if($tilawa->plays_count > 0)
                                        <span><i class="fas fa-headphones"></i> {{ trans_choice('{1} One play|[2,*] :count plays', $tilawa->plays_count) }}</span>
                                    @endif
                                    @if($tilawa->clips_count > 0)
                                        <span><i class="fas fa-mobile-screen"></i> {{ trans_choice('{1} One short|[2,*] :count shorts', $tilawa->clips_count) }}</span>
                                    @endif
                                    @if(filled($tilawa->brand_card))
                                        <span><i class="fas fa-pen"></i> {{ __('Card edited') }}</span>
                                    @endif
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
                            <button type="button" class="btn btn-ghost btn-sm" wire:click="add({{ $tilawa->id }}, false)" wire:loading.attr="disabled" wire:target="add({{ $tilawa->id }}, false)">
                                <i class="fas fa-plus"></i> {{ __('Add') }}
                            </button>
                            <button type="button" class="btn-icon" wire:click="add({{ $tilawa->id }}, true)" wire:loading.attr="disabled" wire:target="add({{ $tilawa->id }}, true)"
                                    title="{{ __('Add and render') }}" aria-label="{{ __('Add and render') }}: {{ $tilawa->title_ar }}">
                                <i class="fas fa-clapperboard"></i>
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
                <div class="lv-dock" wire:key="lv-dock" x-data="{ open: false }" @keydown.escape="open = false">
                    <div class="lv-dock-tray" x-show="open" x-transition.opacity x-cloak>
                        <ul>
                            @foreach($pickedRows as $one)
                                <li wire:key="lv-dock-{{ $one->id }}">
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
                                    <img src="{{ $face->image_url }}" alt="" wire:key="lv-face-{{ $face->id }}">
                                @endforeach
                            </span>
                            <span><strong>{{ $pickedRows->count() }}</strong> {{ __('picked') }}</span>
                            <span class="lv-dock-len"><i class="far fa-clock"></i> {{ \App\Livewire\Admin\LongVideos::length((int) $pickedRows->sum('duration')) }}</span>
                            <i class="fas fa-chevron-up lv-dock-caret" :class="open && 'is-open'"></i>
                        </button>
                        <button type="button" class="lv-dock-clear" wire:click="clearPicked">{{ __('Clear') }}</button>
                        <div class="lv-dock-end">
                            <button type="button" class="btn btn-ghost btn-sm" wire:click="addPicked(false)" wire:loading.attr="disabled" wire:target="addPicked">
                                <i class="fas fa-plus"></i> {{ __('Add to Make') }}
                            </button>
                            <button type="button" class="btn btn-primary btn-sm" wire:click="addPicked(true)" wire:loading.attr="disabled" wire:target="addPicked">
                                <i class="fas fa-clapperboard"></i> {{ __('Add and render') }}
                            </button>
                        </div>
                    </div>
                </div>
            @endif
        </div>

    {{-- Every other stage: a card per video --}}
    @else
        @php($visible = $this->items->take($limit))
        @if($visible->isEmpty())
            <div class="cb-empty">
                <i class="{{ \App\Livewire\Admin\LongVideos::STAGE_ICONS[$stage] }}"></i>
                <p>{{ __('Nothing here right now.') }}</p>
            </div>
        @else
            <div class="cb-grid" wire:loading.class="is-loading" wire:target="selectStage,search,qari,toggleMissing">
                @foreach($visible as $item)
                    @php($tilawa = $item->subject)
                    @php($thumb = $item->thumbnailUrl())
                    @php($rendering = $tilawa->brand_status === 'processing' && $tilawa->production_stage === 'preparing')
                    <article wire:key="lv-card-{{ $item->id }}" class="cb-card cb-card--long_video {{ $openId === $item->id ? 'is-open' : '' }}">
                        <div class="lv-thumb-wrap">
                            <button type="button" class="cb-thumb" wire:click="open({{ $item->id }})" aria-label="{{ __('Open') }}: {{ $item->title }}">
                                @if($thumb)
                                    <img src="{{ $thumb }}" alt="" loading="lazy" class="{{ $tilawa->brand_card_image_url ? '' : 'lv-thumb-photo' }}">
                                @else
                                    <span class="cb-thumb-ph"><i class="{{ \App\Models\ContentItem::TYPE_ICONS['long_video'] }}"></i></span>
                                @endif
                                @if($tilawa->duration)
                                    <span class="cb-dur">{{ $tilawa->formatted_duration }}</span>
                                @endif
                            </button>
                            @if($stage !== 'make' && $tilawa->brand_video_url)
                                <button type="button" class="lv-watch" wire:click="preview({{ $item->id }})" wire:loading.class="is-loading" wire:target="preview({{ $item->id }})" title="{{ __('Preview') }}" aria-label="{{ __('Preview') }}: {{ $item->title }}">
                                    <i class="fas fa-play"></i>
                                </button>
                            @endif
                            @if($stage === 'make' && ! $rendering)
                                <label class="lv-select" title="{{ __('Select') }}">
                                    <input type="checkbox" wire:model="selected" value="{{ $item->id }}" class="lv-check" aria-label="{{ __('Select') }}: {{ $item->title }}">
                                </label>
                            @endif
                        </div>

                        <div class="cb-body">
                            <h3 class="cb-title" title="{{ $item->title }}">{{ $item->title ?: __('Untitled') }}</h3>
                            <div class="cb-meta">
                                @if($item->qari)<span>{{ $item->qari->name }}</span>@endif
                                @if($item->stage_changed_at)<span>{{ $item->stage_changed_at->diffForHumans() }}</span>@endif
                            </div>

                            @if($stage === 'make')
                                @if($rendering)
                                    @php($step = \App\Services\PublishingPipeline::stepOf($tilawa->id))
                                    <div class="lv-state is-rendering">
                                        <i class="fas fa-spinner fa-spin"></i>
                                        @if($step)
                                            {{ \App\Services\PublishingPipeline::stepLabel($step) }}
                                            <span class="lv-state-step">{{ array_search($step, \App\Services\PublishingPipeline::STEPS, true) + 1 }}/{{ count(\App\Services\PublishingPipeline::STEPS) }}</span>
                                        @else
                                            {{ __('Waiting in the queue') }}
                                        @endif
                                    </div>
                                @elseif($item->stage === 'failed')
                                    <div class="lv-state is-failed"><i class="fas fa-triangle-exclamation"></i> {{ __('The render failed') }}</div>
                                @elseif(filled($tilawa->brand_card))
                                    <div class="lv-state"><i class="fas fa-pen"></i> {{ __('Card edited, not rendered') }}</div>
                                @else
                                    <div class="lv-state"><i class="far fa-circle"></i> {{ __('Not rendered') }}</div>
                                @endif
                            @elseif($stage === 'ready')
                                @php($slot = $this->plannedSlots->get($tilawa->id))
                                @if($slot)
                                    <div class="lv-slot {{ $slot['kahf'] ? 'is-kahf' : '' }}">
                                        <i class="{{ $slot['kahf'] ? 'fas fa-book-quran' : 'far fa-clock' }}"></i>
                                        {{ $desk->dayLabel($slot['at']) }} · {{ $slot['at']->translatedFormat('j M') }} · {{ $slot['at']->translatedFormat('g:i A') }}
                                    </div>
                                @endif
                            @elseif($stage === 'scheduled')
                                @php($goesOut = $item->deliveries->filter->isPosted()->min('published_at'))
                                @if($goesOut)
                                    <div class="lv-slot"><i class="far fa-clock"></i> {{ $goesOut->timezone($timezone)->translatedFormat('D j M · g:i A') }}</div>
                                @endif
                            @endif

                            @if(in_array($stage, ['ready', 'scheduled', 'live'], true))
                                <div class="cb-channels">
                                    @foreach($this->channels as $channel)
                                        <span class="cb-chip is-{{ $item->channelState($channel->key) }}" title="{{ $channel->name }}" wire:key="lv-chip-{{ $item->id }}-{{ $channel->key }}">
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
                                    @if($rendering)
                                        <button type="button" class="btn btn-ghost btn-sm" wire:click="open({{ $item->id }})">
                                            <i class="fas fa-up-right-and-down-left-from-center"></i> {{ __('Open') }}
                                        </button>
                                    @else
                                        <button type="button" class="btn btn-primary btn-sm" wire:click="renderVideo({{ $item->id }})" wire:loading.attr="disabled" wire:target="renderVideo({{ $item->id }})">
                                            <i class="fas {{ $item->stage === 'failed' ? 'fa-rotate-right' : 'fa-clapperboard' }}"></i> {{ $item->stage === 'failed' ? __('Render again') : __('Render') }}
                                        </button>
                                        <button type="button" class="btn-icon" wire:click="open({{ $item->id }})" title="{{ __('Edit the card') }}" aria-label="{{ __('Edit the card') }}"><i class="fas fa-pen"></i></button>
                                        <button type="button" class="btn-icon" wire:click="removeFromMake({{ $item->id }})" title="{{ __('Back to Pick') }}" aria-label="{{ __('Back to Pick') }}"><i class="fas fa-xmark"></i></button>
                                    @endif
                                    @break
                                @case('review')
                                    <button type="button" class="btn btn-primary btn-sm" wire:click="approve({{ $item->id }})" wire:loading.attr="disabled" wire:target="approve({{ $item->id }})">
                                        <i class="fas fa-check"></i> {{ __('Approve') }}
                                    </button>
                                    <button type="button" class="btn-icon" wire:click="preview({{ $item->id }})" title="{{ __('Preview') }}" aria-label="{{ __('Preview') }}"><i class="fas fa-play"></i></button>
                                    <button type="button" class="btn-icon cb-danger" wire:click="confirmRemove({{ $item->id }})" title="{{ __('Remove') }}" aria-label="{{ __('Remove') }}"><i class="fas fa-trash-can"></i></button>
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
                            <a href="{{ route('admin.recitations.show', $item->subject_id) }}" class="btn-icon" title="{{ __('Recitation tree') }}" aria-label="{{ __('Recitation tree') }}"><i class="fas fa-sitemap"></i></a>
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

    {{-- Side panel: everything about one video --}}
    @if($this->openItem)
        @php($item = $this->openItem)
        @php($tilawa = $item->subject)
        @php($preparing = $tilawa->production_stage === 'preparing')
        @php($rendering = $preparing && $tilawa->brand_status === 'processing')
        @php($panelStage = $item->stage === 'failed' ? 'make' : $item->stage)
        <div class="cb-panel-backdrop" wire:click="close" x-data @keydown.escape.window="$wire.close()"></div>
        <aside class="cb-panel lv-panel" role="dialog" aria-modal="true" aria-labelledby="lv-panel-title" wire:key="lv-panel-{{ $item->id }}"
               x-data="{ copied: null, copy(text, key) { const done = () => { this.copied = key; setTimeout(() => { if (this.copied === key) this.copied = null }, 1800) }; if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done) } else { const area = document.createElement('textarea'); area.value = text; area.style.position = 'fixed'; area.style.opacity = '0'; document.body.appendChild(area); area.select(); document.execCommand('copy'); area.remove(); done() } } }">
            <header class="cb-panel-head">
                <span class="cb-pill cb-pill--{{ $item->stage }}">
                    <i class="{{ \App\Livewire\Admin\LongVideos::STAGE_ICONS[$panelStage] }}"></i>
                    {{ $item->stage === 'failed' ? __('Failed') : \App\Livewire\Admin\LongVideos::stageName($panelStage) }}
                </span>
                <h2 id="lv-panel-title">{{ $item->title ?: __('Untitled') }}</h2>
                <button type="button" class="btn-icon" wire:click="close" aria-label="{{ __('Close') }}"><i class="fas fa-xmark"></i></button>
            </header>

            <div class="cb-panel-body">
                @if($preparing)
                    {{-- Make & review: the card, its render and the approval --}}
                    @if($rendering)
                        @php($step = \App\Services\PublishingPipeline::stepOf($tilawa->id))
                        @php($current = $step ? array_search($step, \App\Services\PublishingPipeline::STEPS, true) : -1)
                        <section class="lv-progress" aria-live="polite">
                            <h3><i class="fas fa-spinner fa-spin"></i> {{ $step ? __('Rendering') : __('Waiting in the queue') }}</h3>
                            <ol>
                                @foreach(\App\Services\PublishingPipeline::STEPS as $index => $key)
                                    <li class="{{ $index < $current ? 'is-done' : ($index === $current ? 'is-current' : '') }}" wire:key="lv-step-{{ $key }}">
                                        <i class="fas {{ $index < $current ? 'fa-check' : ($index === $current ? 'fa-circle-notch fa-spin' : 'fa-circle') }}"></i>
                                        {{ \App\Services\PublishingPipeline::stepLabel($key) }}
                                    </li>
                                @endforeach
                            </ol>
                            <p class="cb-ch-note">{{ __('The card can be edited again once the render finishes.') }}</p>
                            <div class="lv-progress-actions">
                                <button type="button" class="btn btn-ghost btn-sm lv-cancel" wire:click="cancelRender({{ $item->id }})" wire:loading.attr="disabled" wire:target="cancelRender">
                                    <i class="fas fa-ban" wire:loading.remove wire:target="cancelRender"></i>
                                    <i class="fas fa-spinner fa-spin" wire:loading wire:target="cancelRender"></i>
                                    {{ __('Cancel render') }}
                                </button>
                            </div>
                        </section>
                    @else
                        @if($item->stage === 'review' && $tilawa->brand_video_url)
                            <div class="cb-preview">
                                <video src="{{ $tilawa->brand_video_url }}" poster="{{ $item->thumbnailUrl() }}" controls preload="metadata"></video>
                            </div>
                            <div class="cb-panel-moves">
                                <button type="button" class="btn btn-primary" wire:click="approve({{ $item->id }})" wire:loading.attr="disabled" wire:target="approve">
                                    <i class="fas fa-check"></i> {{ __('Approve') }}
                                </button>
                                <button type="button" class="btn btn-ghost cb-danger" wire:click="confirmRemove({{ $item->id }})">
                                    <i class="fas fa-trash-can"></i> {{ __('Remove') }}
                                </button>
                            </div>
                        @endif

                        @if($item->stage === 'failed' && $tilawa->brand_error)
                            <div class="alert alert-error">{{ \Illuminate\Support\Str::limit($tilawa->brand_error, 400) }}</div>
                        @endif

                        @if($item->stage !== 'review')
                        <section class="lv-card-editor" aria-labelledby="lv-card-title">
                            <h3 id="lv-card-title" class="lv-section-title"><i class="fas fa-wand-magic-sparkles"></i> {{ __('Video card') }}</h3>
                            <div class="lv-card-preview" x-data x-init="const fit = () => $el.style.setProperty('--lv-scale', $el.clientWidth / 1920); fit(); new ResizeObserver(fit).observe($el)">
                                <iframe srcdoc="{{ $this->cardPreview }}" title="{{ __('Live preview') }}" tabindex="-1"></iframe>
                            </div>
                            <div class="lv-fields">
                                <label class="lv-field">
                                    <span>{{ __('Qari name') }}</span>
                                    <input type="text" wire:model.live.debounce.400ms="cardQariName" class="cb-input">
                                    @error('cardQariName')<em class="cb-err">{{ $message }}</em>@enderror
                                </label>
                                <label class="lv-field">
                                    <span>{{ __('Surah name') }}</span>
                                    <input type="text" wire:model.live.debounce.400ms="cardSurahName" class="cb-input">
                                    @error('cardSurahName')<em class="cb-err">{{ $message }}</em>@enderror
                                </label>
                                <label class="lv-field">
                                    <span>{{ __('Rare recitation text') }}</span>
                                    <input type="text" wire:model.live.debounce.400ms="cardRareBadge" class="cb-input" placeholder="{{ __('Leave empty to hide the text.') }}">
                                    @error('cardRareBadge')<em class="cb-err">{{ $message }}</em>@enderror
                                </label>
                                <label class="lv-field lv-field--wide">
                                    <span>{{ __('Description / info (optional)') }}</span>
                                    <textarea wire:model.live.debounce.400ms="cardExtraText" rows="3" class="cb-input" placeholder="{{ __('e.g. where and when the tilawa was recorded') }}"></textarea>
                                    @error('cardExtraText')<em class="cb-err">{{ $message }}</em>@enderror
                                </label>
                            </div>
                            <div class="cb-panel-moves">
                                <button type="button" class="btn btn-primary" wire:click="saveAndRender" wire:loading.attr="disabled" wire:target="saveAndRender">
                                    <i class="fas fa-clapperboard"></i> {{ $item->stage === 'make' ? __('Save and render') : __('Save and render again') }}
                                </button>
                                <button type="button" class="btn btn-ghost" wire:click="saveCard" wire:loading.attr="disabled" wire:target="saveCard">
                                    <i class="fas fa-floppy-disk"></i> {{ __('Save only') }}
                                </button>
                                <button type="button" class="btn btn-ghost cb-danger" wire:click="removeFromMake({{ $item->id }})">
                                    <i class="fas fa-xmark"></i> {{ __('Back to Pick') }}
                                </button>
                            </div>
                        </section>
                        @endif
                    @endif
                @else
                    {{-- Approved: post it, then follow it --}}
                    @if($tilawa->brand_video_url)
                        <div class="cb-preview">
                            <video src="{{ $tilawa->brand_video_url }}" poster="{{ $item->thumbnailUrl() }}" controls preload="none"></video>
                        </div>
                    @endif

                    @php($slot = $this->plannedSlots->get($tilawa->id))
                    @php($slotShown = $slot && $item->stage === 'ready' && ! $item->isBeingSent())
                    @if($slotShown)
                        @include('livewire.admin.partials.slot-box', ['slot' => $slot['at'], 'kahf' => $slot['kahf']])
                    @endif

                    @if($tilawa->brand_video_path)
                        @php($filePath = str_replace('/', DIRECTORY_SEPARATOR, \Illuminate\Support\Facades\Storage::disk(config('publishing.disk'))->path($tilawa->brand_video_path)))
                        <div class="lv-files">
                            <a href="{{ route('admin.publishing.production.download', $tilawa) }}" class="btn btn-ghost btn-sm"><i class="fas fa-download"></i> {{ __('Download video') }}</a>
                            @if(PHP_OS_FAMILY !== 'Linux')
                                <button type="button" class="btn btn-ghost btn-sm" wire:click.renderless="revealVideo({{ $item->id }})"><i class="fas fa-folder-open"></i> {{ __('Show in folder') }}</button>
                            @endif
                            <button type="button" class="btn btn-ghost btn-sm" @click="copy(@js($filePath), 'path')">
                                <i class="fas" :class="copied === 'path' ? 'fa-check' : 'fa-copy'"></i>
                                <span x-text="copied === 'path' ? @js(__('Path copied')) : @js(__('Copy file path'))"></span>
                            </button>
                        </div>
                    @endif

                    @php($copy = $desk->copy($tilawa))
                    <section class="lv-copy" aria-labelledby="lv-copy-title">
                        <h3 id="lv-copy-title" class="lv-section-title"><i class="fas fa-align-right"></i> {{ __('Texts to paste') }}</h3>
                        @foreach([
                            'yt-title' => ['fa-brands fa-youtube', __('YouTube title'), $copy['youtube_title']],
                            'yt-description' => ['fa-brands fa-youtube', __('YouTube description'), $copy['youtube_description']],
                        ] as $key => [$icon, $label, $text])
                            <div class="lv-copy-field" wire:key="lv-copy-{{ $key }}">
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
                    <section class="cb-deliveries" aria-labelledby="lv-channels-title">
                        <h3 id="lv-channels-title">{{ __('Channels') }}</h3>
                        @forelse($this->channels as $channel)
                            @php($delivery = $item->deliveryTo($channel->key))
                            @php($state = $item->channelState($channel->key))
                            <div class="cb-ch is-{{ $state }}" wire:key="lv-ch-{{ $item->id }}-{{ $channel->key }}">
                                <div class="cb-ch-head">
                                    <i class="{{ $channel->icon() }}"></i>
                                    <strong>{{ $channel->name }}</strong>
                                    <span class="cb-ch-state">
                                        @switch($state)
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
                                @elseif($channel->auto_post && $state === 'idle' && ! $delivery?->isStopped() && in_array($item->stage, ['ready', 'scheduled'], true))
                                    <p class="cb-ch-note">{{ __('Goes out by itself.') }}</p>
                                    @if(! $slotShown && $this->canPostNow($item, $channel))
                                        <button type="button" class="btn btn-primary btn-sm" wire:click="confirmPostNow({{ $item->id }}, '{{ $channel->key }}')">
                                            <i class="fas fa-paper-plane"></i> {{ __('Post now on :channel', ['channel' => $channel->label()]) }}
                                        </button>
                                    @endif
                                @else
                                    @if($state === 'failed')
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
                            @if($tilawa->brand_video_path)
                                <button type="button" class="btn btn-ghost" wire:click="backToReview({{ $item->id }})" wire:loading.attr="disabled" wire:target="backToReview">
                                    <i class="fas fa-eye"></i> {{ __('Back to Review') }}
                                </button>
                            @endif
                            <button type="button" class="btn btn-ghost cb-danger" wire:click="confirmSendBack({{ $item->id }})">
                                <i class="fas fa-rotate-left"></i> {{ __('Back to the card') }}
                            </button>
                        </div>
                    @endif
                @endif

                <dl class="cb-facts">
                    @if($item->qari)<div><dt>{{ __('Qari') }}</dt><dd>{{ $item->qari->name }}</dd></div>@endif
                    @if($tilawa->duration)<div><dt>{{ __('Duration') }}</dt><dd>{{ $tilawa->formatted_duration }}</dd></div>@endif
                    @if($item->approved_at)<div><dt>{{ __('Approved') }}</dt><dd>{{ $item->approved_at->diffForHumans() }}</dd></div>@endif
                    @if($tilawa->status === 'active')
                        <div><dt>{{ __('On the site') }}</dt><dd><a href="{{ route('tilawa.show', $tilawa) }}" target="_blank" rel="noopener">{{ __('Open the page') }}</a></dd></div>
                        <div><dt>{{ __('Site plays') }}</dt><dd>{{ number_format((int) $tilawa->plays_count) }}</dd></div>
                    @endif
                    <div><dt>{{ __('Recitation') }}</dt><dd><a href="{{ route('admin.recitations.show', $tilawa) }}">{{ __('Recitation tree') }}</a></dd></div>
                </dl>
            </div>
        </aside>
    @endif

    @include('livewire.admin.partials.post-now-dialog')
    @include('livewire.admin.partials.channel-delete-dialog')

    {{-- Send back confirmation — an in-page modal, never the browser's confirm() --}}
    @if($confirmingSendBackId !== null)
        <div class="modal-backdrop" wire:click.self="cancelSendBack" x-data @keydown.escape.window="$wire.cancelSendBack()">
            <div class="modal" style="max-width:480px">
                <div class="modal-title"><i class="fas fa-rotate-left" style="color:var(--red)"></i> {{ __('Back to the card?') }}</div>
                <p class="cb-modal-text">{{ __('The rendered video is dropped and the video goes back to Make, to be rendered again after you edit its card.') }}</p>
                <div class="cb-modal-actions">
                    <button type="button" wire:click="cancelSendBack" class="btn btn-ghost">{{ __('Cancel') }}</button>
                    <button type="button" wire:click="sendBack" class="btn btn-danger" wire:loading.attr="disabled" wire:target="sendBack">
                        <i class="fas fa-rotate-left"></i> {{ __('Back to the card') }}
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- Video preview --}}
    @if($this->previewItem)
        @php($previewing = $this->previewItem)
        <div class="modal-backdrop" wire:click.self="closePreview" x-data @keydown.escape.window="$wire.closePreview()" wire:key="lv-preview-{{ $previewing->id }}">
            <div class="modal lv-preview-modal">
                <div class="modal-title">
                    <i class="fas fa-play"></i>
                    <span class="lv-preview-title">{{ $previewing->title ?: __('Untitled') }}</span>
                    <button type="button" class="btn-icon" wire:click="closePreview" aria-label="{{ __('Close') }}"><i class="fas fa-xmark"></i></button>
                </div>
                <div class="cb-preview">
                    <video src="{{ $previewing->subject->brand_video_url }}" poster="{{ $previewing->thumbnailUrl() }}" controls autoplay preload="metadata"></video>
                </div>
                @if($previewing->stage === 'review')
                    <div class="cb-modal-actions">
                        <button type="button" wire:click="confirmRemove({{ $previewing->id }})" class="btn btn-ghost cb-danger">
                            <i class="fas fa-trash-can"></i> {{ __('Remove') }}
                        </button>
                        <button type="button" wire:click="approve({{ $previewing->id }})" class="btn btn-primary" wire:loading.attr="disabled" wire:target="approve">
                            <i class="fas fa-check"></i> {{ __('Approve') }}
                        </button>
                    </div>
                @elseif($previewing->stage === 'ready')
                    <div class="cb-modal-actions">
                        <button type="button" wire:click="backToReview({{ $previewing->id }})" class="btn btn-ghost" wire:loading.attr="disabled" wire:target="backToReview">
                            <i class="fas fa-rotate-left"></i> {{ __('Back to Review') }}
                        </button>
                    </div>
                @endif
            </div>
        </div>
    @endif

    {{-- Remove confirmation --}}
    @if($confirmingRemoveId !== null)
        <div class="modal-backdrop" wire:click.self="cancelRemove" x-data @keydown.escape.window="$wire.cancelRemove()">
            <div class="modal" style="max-width:480px">
                <div class="modal-title"><i class="fas fa-trash-can" style="color:var(--red)"></i> {{ __('Remove this video?') }}</div>
                <p class="cb-modal-text">{{ __('The rendered video is deleted and the recitation goes back to Make. Its card settings are kept.') }}</p>
                <div class="cb-modal-actions">
                    <button type="button" wire:click="cancelRemove" class="btn btn-ghost">{{ __('Cancel') }}</button>
                    <button type="button" wire:click="removeVideo" class="btn btn-danger" wire:loading.attr="disabled" wire:target="removeVideo">
                        <i class="fas fa-trash-can"></i> {{ __('Remove') }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
