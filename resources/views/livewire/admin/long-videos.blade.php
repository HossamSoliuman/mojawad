<div class="cb cb--long_video lv">
    @if($this->hasRendering)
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
            <select wire:model.live="qari" class="cb-select" aria-label="{{ __('Qari') }}">
                <option value="">{{ __('All qaris') }}</option>
                @foreach($this->qaris as $q)
                    <option value="{{ $q->id }}" wire:key="lv-qari-{{ $q->id }}">{{ $q->name }}</option>
                @endforeach
            </select>
        </div>
    </div>

    {{-- Stage toolbar --}}
    @if($stage === 'pick' && $this->pickList->isNotEmpty())
        <div class="lv-toolbar">
            <button type="button" class="btn btn-ghost btn-sm" wire:click="togglePickAll">
                <i class="fas fa-check-double"></i> {{ __('Pick all shown') }}
            </button>
            <div class="lv-toolbar-end" x-show="$wire.picked.length > 0" x-cloak>
                <span class="lv-picked"><strong x-text="$wire.picked.length"></strong> {{ __('picked') }}</span>
                <button type="button" class="btn btn-ghost btn-sm" wire:click="addPicked(false)" wire:loading.attr="disabled" wire:target="addPicked">
                    <i class="fas fa-plus"></i> {{ __('Add to Make') }}
                </button>
                <button type="button" class="btn btn-primary btn-sm" wire:click="addPicked(true)" wire:loading.attr="disabled" wire:target="addPicked">
                    <i class="fas fa-clapperboard"></i> {{ __('Add and render') }}
                </button>
            </div>
        </div>
    @elseif($stage === 'make' && $this->items->isNotEmpty())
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
        @if($rows->isEmpty())
            <div class="cb-empty">
                <i class="{{ \App\Livewire\Admin\LongVideos::STAGE_ICONS['pick'] }}"></i>
                <p>{{ __('Every recitation already has a long video.') }}</p>
            </div>
        @else
            <div class="lv-pick" wire:loading.class="is-loading" wire:target="selectStage,search,qari">
                @foreach($rows as $tilawa)
                    <div class="lv-row" wire:key="lv-pick-{{ $tilawa->id }}">
                        <label class="lv-row-pick">
                            <input type="checkbox" wire:model="picked" value="{{ $tilawa->id }}" class="lv-check" aria-label="{{ __('Pick') }}: {{ $tilawa->title_ar }}">
                            <img src="{{ $tilawa->cover_image ? $tilawa->cover_url : $tilawa->qari?->image_url }}" class="lv-row-photo" alt="" loading="lazy">
                            <span class="lv-row-main">
                                <span class="lv-row-title">{{ $tilawa->title_ar }}</span>
                                <span class="cb-meta">
                                    @if($tilawa->qari)<span>{{ $tilawa->qari->name }}</span>@endif
                                    @if($tilawa->duration)<span>{{ $tilawa->formatted_duration }}</span>@endif
                                    <span>{{ $tilawa->created_at?->diffForHumans() }}</span>
                                </span>
                            </span>
                        </label>
                        <button type="button" class="btn btn-ghost btn-sm" wire:click="add({{ $tilawa->id }})" wire:loading.attr="disabled" wire:target="add({{ $tilawa->id }})">
                            <i class="fas fa-plus"></i> {{ __('Add') }}
                        </button>
                    </div>
                @endforeach
            </div>

            @if($this->pickList->count() > $limit)
                <div class="cb-more">
                    <button type="button" class="btn btn-ghost" wire:click="loadMore" wire:loading.attr="disabled" wire:target="loadMore">
                        <i class="fas fa-angles-down"></i> {{ __('Show more') }}
                    </button>
                </div>
            @endif
        @endif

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
                                    <button type="button" class="btn-icon" wire:click="open({{ $item->id }})" title="{{ __('Watch') }}" aria-label="{{ __('Watch') }}"><i class="fas fa-play"></i></button>
                                    @break
                                @case('ready')
                                    <button type="button" class="btn btn-primary btn-sm" wire:click="open({{ $item->id }})">
                                        <i class="fas fa-paper-plane"></i> {{ __('Post') }}
                                    </button>
                                    @break
                                @default
                                    <button type="button" class="btn btn-ghost btn-sm" wire:click="open({{ $item->id }})">
                                        <i class="fas fa-up-right-and-down-left-from-center"></i> {{ __('Open') }}
                                    </button>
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
                            </div>
                        @endif

                        @if($item->stage === 'failed' && $tilawa->brand_error)
                            <div class="alert alert-error">{{ \Illuminate\Support\Str::limit($tilawa->brand_error, 400) }}</div>
                        @endif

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
                                <div class="lv-field lv-field--wide lv-toggles">
                                    <label><input type="checkbox" wire:model.live="cardAnimatePhoto"> {{ __('Photo drifts gently up & down') }}</label>
                                    <label><input type="checkbox" wire:model.live="cardAnimateText"> {{ __('Text rises & fades in') }}</label>
                                </div>
                            </div>
                            <div class="cb-panel-moves">
                                <button type="button" class="btn {{ $item->stage === 'review' ? 'btn-ghost' : 'btn-primary' }}" wire:click="saveAndRender" wire:loading.attr="disabled" wire:target="saveAndRender">
                                    <i class="fas fa-clapperboard"></i> {{ $item->stage === 'make' ? __('Save and render') : __('Save and render again') }}
                                </button>
                                <button type="button" class="btn btn-ghost" wire:click="saveCard" wire:loading.attr="disabled" wire:target="saveCard">
                                    <i class="fas fa-floppy-disk"></i> {{ __('Save only') }}
                                </button>
                                @if($item->stage !== 'review')
                                    <button type="button" class="btn btn-ghost cb-danger" wire:click="removeFromMake({{ $item->id }})">
                                        <i class="fas fa-xmark"></i> {{ __('Back to Pick') }}
                                    </button>
                                @endif
                            </div>
                        </section>
                    @endif
                @else
                    {{-- Approved: post it, then follow it --}}
                    @if($tilawa->brand_video_url)
                        <div class="cb-preview">
                            <video src="{{ $tilawa->brand_video_url }}" poster="{{ $item->thumbnailUrl() }}" controls preload="none"></video>
                        </div>
                    @endif

                    @php($slot = $this->plannedSlots->get($tilawa->id))
                    @if($slot && $item->stage === 'ready')
                        <div class="lv-slot-box {{ $slot['kahf'] ? 'is-kahf' : '' }}">
                            <i class="{{ $slot['kahf'] ? 'fas fa-book-quran' : 'far fa-calendar-check' }}"></i>
                            <div>
                                <strong>{{ $desk->dayLabel($slot['at']) }} · {{ $slot['at']->translatedFormat('j F') }} · {{ $slot['at']->translatedFormat('g:i A') }}</strong>
                                <span>{{ $slot['kahf'] ? __('Kept for Friday, the day of Al-Kahf.') : __('Its planned slot. Schedule it on each platform for this time.') }}</span>
                            </div>
                        </div>
                    @endif

                    @if($tilawa->brand_video_path)
                        @php($filePath = str_replace('/', DIRECTORY_SEPARATOR, \Illuminate\Support\Facades\Storage::disk(config('publishing.disk'))->path($tilawa->brand_video_path)))
                        <div class="lv-files">
                            <a href="{{ route('admin.publishing.production.download', $tilawa) }}" class="btn btn-ghost btn-sm"><i class="fas fa-download"></i> {{ __('Download video') }}</a>
                            <button type="button" class="btn btn-ghost btn-sm" wire:click.renderless="revealVideo({{ $item->id }})"><i class="fas fa-folder-open"></i> {{ __('Show in folder') }}</button>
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
                            'fb-text' => ['fa-brands fa-facebook', __('Facebook post'), $copy['facebook_text']],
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
                                        <button type="button" class="btn-icon" wire:click="unmarkPosted('{{ $channel->key }}')" title="{{ __('Undo') }}" aria-label="{{ __('Undo') }}"><i class="fas fa-rotate-left"></i></button>
                                    </div>
                                    @error("links.{$channel->key}")<p class="cb-err">{{ $message }}</p>@enderror
                                @else
                                    @if(isset($uploadLinks[$channel->key]))
                                        <a href="{{ $uploadLinks[$channel->key] }}" target="_blank" rel="noopener" class="cb-ch-link"><i class="fas fa-arrow-up-from-bracket"></i> {{ __('Open the upload page') }}</a>
                                    @endif
                                    <div class="cb-ch-form">
                                        <input type="url" wire:model="links.{{ $channel->key }}" placeholder="{{ __('Link to the post (optional)') }}" class="cb-input" aria-label="{{ __('Link') }}">
                                        <input type="datetime-local" wire:model="times.{{ $channel->key }}" class="cb-input" aria-label="{{ __('Goes live at') }}">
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
</div>
