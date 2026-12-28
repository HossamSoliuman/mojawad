<div class="cb cb--post lv ps"
     x-data="{
         copied: null,
         copy(text, key) {
             const done = () => { this.copied = key; setTimeout(() => { if (this.copied === key) this.copied = null }, 1800) };
             if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done); return }
             const area = document.createElement('textarea');
             area.value = text; area.style.position = 'fixed'; area.style.opacity = '0';
             document.body.appendChild(area); area.select(); document.execCommand('copy'); area.remove(); done();
         },
     }">

    {{-- Stages --}}
    <div class="cb-bar">
        <nav class="cb-stages" role="tablist" aria-label="{{ __('Stages') }}">
            @foreach(\App\Livewire\Admin\Posts::STAGES as $key)
                <button type="button" role="tab" wire:key="ps-stage-{{ $key }}"
                        wire:click="selectStage('{{ $key }}')"
                        aria-selected="{{ $stage === $key ? 'true' : 'false' }}"
                        class="cb-stage cb-stage--{{ $key }} {{ $stage === $key ? 'is-active' : '' }}">
                    <i class="{{ \App\Livewire\Admin\Posts::STAGE_ICONS[$key] }}"></i>
                    <span>{{ \App\Livewire\Admin\Posts::stageName($key) }}</span>
                    <span class="cb-count">{{ $this->counts[$key] }}</span>
                    @if($key === 'ready' && $this->counts['failed'] > 0)
                        <span class="lv-alert-dot" title="{{ __('Failed') }}: {{ $this->counts['failed'] }}"></span>
                    @endif
                </button>
            @endforeach
        </nav>

        <div class="cb-tools">
            <label class="cb-search">
                <i class="fas fa-magnifying-glass"></i>
                <input type="search" wire:model.live.debounce.350ms="search" placeholder="{{ __('Search the posts') }}" aria-label="{{ __('Search') }}">
            </label>
            <x-select wire:model.live="categoryFilter" class="cb-select" aria-label="{{ __('Category') }}">
                <option value="">{{ __('All categories') }}</option>
                @foreach($categoryList as $key => $meta)
                    <option value="{{ $key }}" wire:key="ps-cat-{{ $key }}">{{ __($meta['label']) }}</option>
                @endforeach
            </x-select>
        </div>
    </div>

    {{-- Stage toolbar --}}
    @if($stage === 'make')
        <div class="lv-toolbar">
            <span class="lv-toolbar-note">
                {{ trans_choice('{0} No drafts.|{1} One draft|[2,*] :count drafts', $this->counts['make']) }}@if($this->needImageCount > 0) · <span class="ps-need">{{ trans_choice('{1} one needs an image|[2,*] :count need an image', $this->needImageCount) }}</span>@endif
            </span>
            <div class="lv-toolbar-end">
                <button type="button" class="btn btn-ghost btn-sm" wire:click="openBrief">
                    <i class="fas fa-book-open-reader"></i> {{ __('Writing brief') }}
                    @if($this->campaign?->editLessonList())
                        <span class="cb-count">{{ count($this->campaign->editLessonList()) }}</span>
                    @endif
                </button>
                <button type="button" class="btn btn-primary btn-sm" wire:click="openWriter">
                    <i class="fas fa-wand-magic-sparkles"></i> {{ __('Write with AI') }}
                </button>
            </div>
        </div>
    @elseif($stage === 'review' && $this->items->isNotEmpty())
        <div class="lv-toolbar">
            <span class="lv-toolbar-note" x-show="$wire.selected.length === 0">
                {{ trans_choice('{1} One post waits for your read.|[2,*] :count posts wait for your read.', $this->counts['review']) }}
            </span>
            <span class="lv-picked" x-show="$wire.selected.length > 0" x-cloak><strong x-text="$wire.selected.length"></strong> {{ __('selected') }}</span>
            <div class="lv-toolbar-end">
                <button type="button" class="btn btn-ghost btn-sm" x-show="$wire.selected.length > 0" x-cloak wire:click="approveSelected" wire:loading.attr="disabled" wire:target="approveSelected">
                    <i class="fas fa-check-double"></i> {{ __('Approve selected') }}
                </button>
                <button type="button" class="btn btn-primary btn-sm" wire:click="openReader">
                    <i class="fas fa-book-open"></i> {{ __('Read and decide') }}
                </button>
            </div>
        </div>
    @elseif($stage === 'ready' && $this->items->isNotEmpty())
        <div class="lv-toolbar">
            <span class="lv-toolbar-note">
                <i class="far fa-clock"></i>
                {{ __(':count a week: :daily, and on Friday :friday.', [
                    'count' => $desk->weekly(),
                    'daily' => implode(' · ', config('publishing.facebook.cadence.daily', [])),
                    'friday' => implode(' · ', config('publishing.facebook.cadence.friday', [])),
                ]) }}
            </span>
        </div>
    @elseif($stage === 'live' && ($this->missingCount > 0 || $missing))
        <div class="lv-toolbar">
            <button type="button" wire:click="toggleMissing" class="cb-kind {{ $missing ? 'is-active' : '' }}">
                <i class="fas fa-triangle-exclamation"></i> {{ __('Missing a channel') }}
                <span class="cb-count">{{ $this->missingCount }}</span>
            </button>
        </div>
    @endif

    {{-- A card per post --}}
    @php($visible = $this->items->take($limit))
    @if($visible->isEmpty())
        <div class="cb-empty">
            <i class="{{ \App\Livewire\Admin\Posts::STAGE_ICONS[$stage] }}"></i>
            <p>{{ __('Nothing here right now.') }}</p>
            @if($stage === 'make' || $stage === 'review')
                <div class="ps-empty-moves">
                    <button type="button" class="btn btn-ghost btn-sm" wire:click="newPost"><i class="fas fa-pen-nib"></i> {{ __('Write a post') }}</button>
                    <button type="button" class="btn btn-primary btn-sm" wire:click="openWriter"><i class="fas fa-wand-magic-sparkles"></i> {{ __('Write with AI') }}</button>
                </div>
            @endif
        </div>
    @else
        <div class="cb-grid ps-grid" wire:loading.class="is-loading" wire:target="selectStage,search,categoryFilter,toggleMissing">
            @foreach($visible as $item)
                @php($post = $item->subject)
                @php($cat = $post->categoryPresentation())
                @php($hasImage = $post->hasImage())
                <article wire:key="ps-card-{{ $item->id }}" class="cb-card cb-card--post ps-card {{ $openId === $item->id ? 'is-open' : '' }} {{ $item->stage === 'failed' ? 'is-failed' : '' }}" style="--cat: {{ $cat['color'] }}">
                    <div class="lv-thumb-wrap">
                        <button type="button" class="cb-thumb ps-thumb" wire:click="{{ $stage === 'review' ? 'openReader('.$item->id.')' : 'open('.$item->id.')' }}"
                                aria-label="{{ $stage === 'review' ? __('Read') : __('Open') }}: {{ $post->title }}">
                            @if($hasImage)
                                <img src="{{ route('admin.social.poster', $post) }}?v={{ $post->imageVersion() }}" alt="{{ $post->alt_text }}" loading="lazy">
                            @else
                                <span class="ps-thumb-ph">
                                    <i class="fas {{ $cat['icon'] }}"></i>
                                    @if($stage === 'make')
                                        <span class="ps-thumb-need"><i class="fas fa-image"></i> {{ __('Needs an image') }}</span>
                                    @endif
                                </span>
                            @endif
                            <span class="ps-cat"><i class="fas {{ $cat['icon'] }}"></i> {{ __($cat['label']) }}</span>
                        </button>
                        @if($stage === 'review')
                            <label class="lv-select" title="{{ __('Select') }}">
                                <input type="checkbox" wire:model="selected" value="{{ $item->id }}" class="lv-check" aria-label="{{ __('Select') }}: {{ $post->title }}">
                            </label>
                        @endif
                    </div>

                    <div class="cb-body">
                        <h3 class="cb-title" title="{{ $post->title }}">{{ $post->title ?: __('Untitled') }}</h3>
                        <p class="ps-hook" dir="auto">{{ $post->hook }}</p>
                        <div class="cb-meta">
                            <span>{{ $post->length === 'long' ? __('Long post') : __('Short post') }}</span>
                            <span>{{ trans_choice('{1} One character|[2,*] :count characters', \App\Livewire\Admin\Posts::length($post)) }}</span>
                            @if($post->tilawa)
                                <span class="ps-meta-tilawa" title="{{ $post->tilawa->title_ar }}"><i class="fas fa-book-quran"></i> {{ $post->tilawa->qari?->name ?? $post->tilawa->title_ar }}</span>
                            @endif
                        </div>

                        @if($item->stage === 'failed')
                            <div class="lv-state is-failed"><i class="fas fa-triangle-exclamation"></i> {{ __('Facebook refused it') }}</div>
                        @elseif($stage === 'ready')
                            @php($slot = $this->plannedSlots->get($item->id))
                            @if($slot)
                                <div class="lv-slot"><i class="far fa-clock"></i> {{ $desk->dayLabel($slot) }} · {{ $slot->translatedFormat('j M') }} · {{ $slot->translatedFormat('g:i A') }}</div>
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
                                    <span class="cb-chip is-{{ $item->channelState($channel->key) }}" title="{{ $channel->name }}" wire:key="ps-chip-{{ $item->id }}-{{ $channel->key }}">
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
                                <button type="button" class="btn {{ $hasImage ? 'btn-ghost' : 'btn-primary' }} btn-sm" wire:click="open({{ $item->id }})">
                                    <i class="fas {{ $hasImage ? 'fa-pen' : 'fa-image' }}"></i> {{ $hasImage ? __('Edit') : __('Add an image') }}
                                </button>
                                <button type="button" class="btn-icon" wire:click="sendToReview({{ $item->id }})" wire:loading.attr="disabled" wire:target="sendToReview({{ $item->id }})"
                                        title="{{ __('Send to Review') }}" aria-label="{{ __('Send to Review') }}"><i class="fas fa-eye"></i></button>
                                <button type="button" class="btn-icon cb-danger" wire:click="confirmDiscard({{ $item->id }})" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fas fa-trash-can"></i></button>
                                @break
                            @case('review')
                                <button type="button" class="btn btn-primary btn-sm" wire:click="approve({{ $item->id }})" wire:loading.attr="disabled" wire:target="approve({{ $item->id }})">
                                    <i class="fas fa-check"></i> {{ __('Approve') }}
                                </button>
                                <button type="button" class="btn-icon" wire:click="open({{ $item->id }})" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"><i class="fas fa-pen"></i></button>
                                <button type="button" class="btn-icon" wire:click="backToWrite({{ $item->id }})" wire:loading.attr="disabled" wire:target="backToWrite({{ $item->id }})"
                                        title="{{ __('Back to Write') }}" aria-label="{{ __('Back to Write') }}"><i class="fas fa-rotate-left"></i></button>
                                <button type="button" class="btn-icon cb-danger" wire:click="confirmDiscard({{ $item->id }})" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fas fa-trash-can"></i></button>
                                @break
                            @case('ready')
                                <button type="button" class="btn btn-primary btn-sm" wire:click="open({{ $item->id }})">
                                    <i class="fas fa-paper-plane"></i> {{ __('Post') }}
                                </button>
                                @if($item->stage !== 'failed')
                                    <button type="button" class="btn-icon" wire:click="backToReview({{ $item->id }})" wire:loading.attr="disabled" wire:target="backToReview({{ $item->id }})" title="{{ __('Back to Review') }}" aria-label="{{ __('Back to Review') }}"><i class="fas fa-rotate-left"></i></button>
                                @endif
                                @break
                            @default
                                <button type="button" class="btn btn-ghost btn-sm" wire:click="open({{ $item->id }})">
                                    <i class="fas fa-up-right-and-down-left-from-center"></i> {{ __('Open') }}
                                </button>
                                @php($facebook = $item->deliveryTo('facebook'))
                                @if($facebook?->external_url)
                                    <a href="{{ $facebook->external_url }}" target="_blank" rel="noopener" class="btn-icon" title="{{ __('Open the post') }}" aria-label="{{ __('Open the post') }}"><i class="fas fa-arrow-up-right-from-square"></i></a>
                                @endif
                                @if($this->canDeleteFromFacebook($item))
                                    <button type="button" class="btn-icon cb-danger" wire:click="confirmFacebookDelete({{ $item->id }})" title="{{ __('Delete from Facebook') }}" aria-label="{{ __('Delete from Facebook') }}"><i class="fas fa-trash-can"></i></button>
                                @endif
                        @endswitch
                        @if($post->tilawa_id)
                            <a href="{{ route('admin.recitations.show', $post->tilawa_id) }}" class="btn-icon" title="{{ __('Recitation tree') }}" aria-label="{{ __('Recitation tree') }}"><i class="fas fa-sitemap"></i></a>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>

        @if($this->items->count() > $limit)
            <div class="cb-more" wire:intersect.margin.300px="loadMore">
                <button type="button" class="btn btn-ghost" wire:click="loadMore" wire:loading.attr="disabled" wire:target="loadMore">
                    <i class="fas fa-angles-down"></i> {{ __('Show more') }}
                </button>
            </div>
        @endif
    @endif

    {{-- Side panel: write one post, or send it out --}}
    @if($composing || $this->openItem)
        @php($item = $composing ? null : $this->openItem)
        @php($post = $item?->subject)
        @php($panelStage = $composing ? 'make' : ($item->stage === 'failed' ? 'ready' : $item->stage))
        @php($editable = $composing || in_array($panelStage, ['make', 'review'], true) || $editing)
        @php($cat = \App\Models\FacebookPost::categoryMeta((string) ($draft['category'] ?? '')))
        <div class="cb-panel-backdrop" wire:click="close" x-data @keydown.escape.window="if (! document.querySelector('.modal-backdrop')) $wire.close()"></div>
        <aside class="cb-panel lv-panel ps-panel" role="dialog" aria-modal="true" aria-labelledby="ps-panel-title" wire:key="ps-panel-{{ $item?->id ?? 'new' }}">
            <header class="cb-panel-head">
                <span class="cb-pill cb-pill--{{ $item?->stage ?? 'make' }}">
                    <i class="{{ \App\Livewire\Admin\Posts::STAGE_ICONS[$panelStage] }}"></i>
                    {{ $item?->stage === 'failed' ? __('Failed') : \App\Livewire\Admin\Posts::stageName($panelStage) }}
                </span>
                <h2 id="ps-panel-title">{{ $composing ? __('New post') : ($post->title ?: __('Untitled')) }}</h2>
                <button type="button" class="btn-icon" wire:click="close" aria-label="{{ __('Close') }}"><i class="fas fa-xmark"></i></button>
            </header>

            <div class="cb-panel-body">
                @if($editable)
                    @if($composing && $this->writerEnabled)
                        <button type="button" class="btn btn-ghost ps-ai-start" wire:click="openWriter({{ $draft['tilawa_id'] ?? 'null' }})">
                            <i class="fas fa-wand-magic-sparkles"></i> {{ $this->draftTilawa ? __('Write it with AI for this recitation') : __('Write it with AI') }}
                        </button>
                    @endif

                    {{-- The editor, with the post as Facebook shows it --}}
                    @php($imageUrl = $image ? (method_exists($image, 'temporaryUrl') ? $image->temporaryUrl() : null) : ($post?->hasImage() ? route('admin.social.poster', $post).'?v='.$post->imageVersion() : null))
                    @php($link = $post?->listenLink('facebook') ?? ($this->draftTilawa && $this->draftTilawa->status === 'active' ? route('tilawa.show', $this->draftTilawa) : null))
                    <section class="ps-fb"
                             x-data="{
                                 open: false,
                                 uploading: false,
                                 progress: 0,
                                 over: false,
                                 fold: {{ \App\Livewire\Admin\Posts::FOLD }},
                                 link: @js($link),
                                 text() {
                                     const d = $wire.draft || {};
                                     return [d.hook, d.body, d.cta, this.link, d.hashtags].map(s => (s || '').trim()).filter(Boolean).join('\n\n');
                                 },
                                 shown() { const t = this.text(); return this.open || t.length <= this.fold ? t : t.slice(0, this.fold).trimEnd() },
                                 send(file) {
                                     if (! file || ! file.type.startsWith('image/')) return;
                                     this.uploading = true; this.progress = 0;
                                     $wire.upload('image', file, () => { this.uploading = false }, () => { this.uploading = false }, (event) => { this.progress = event.detail.progress });
                                 },
                                 paste(event) {
                                     const file = [...(event.clipboardData?.files || [])].find(f => f.type.startsWith('image/'));
                                     if (file) { event.preventDefault(); this.send(file) }
                                 },
                             }"
                             @paste.window="paste($event)">
                        <div class="ps-fb-head">
                            <span class="ps-fb-avatar"><x-brand.mark :size="22" /></span>
                            <span class="ps-fb-page">
                                <strong>{{ config('app.name') }}</strong>
                                <small><i class="fas fa-earth-africa"></i></small>
                            </span>
                        </div>
                        <div class="ps-fb-text" dir="auto">
                            <span x-text="shown()"></span><template x-if="! open && text().length > fold"><span>… <button type="button" class="ps-fb-more" @click="open = true">{{ __('See more') }}</button></span></template>
                            <span class="ps-fb-empty" x-show="text() === ''">{{ __('The post appears here as you write it.') }}</span>
                        </div>

                        <div class="ps-fb-image {{ $imageUrl ? 'has-image' : '' }}" :class="over && 'is-over'"
                             @dragover.prevent="over = true" @dragleave.prevent="over = false"
                             @drop.prevent="over = false; send($event.dataTransfer.files[0])">
                            @if($imageUrl)
                                <img src="{{ $imageUrl }}" alt="{{ $draft['alt_text'] ?? '' }}">
                                <div class="ps-fb-image-tools">
                                    <label class="btn btn-ghost btn-sm">
                                        <i class="fas fa-arrows-rotate"></i> {{ __('Replace') }}
                                        <input type="file" accept="image/*" class="ps-file" @change="send($event.target.files[0]); $event.target.value = ''">
                                    </label>
                                    <button type="button" class="btn btn-ghost btn-sm cb-danger" wire:click="removeImage" wire:loading.attr="disabled" wire:target="removeImage">
                                        <i class="fas fa-trash-can"></i> {{ __('Remove') }}
                                    </button>
                                </div>
                            @else
                                <label class="ps-drop">
                                    <i class="fas fa-image"></i>
                                    <strong>{{ __('Drop, paste or choose an image') }}</strong>
                                    <span>{{ __('Ctrl + V pastes a copied image') }}</span>
                                    <input type="file" accept="image/*" class="ps-file" @change="send($event.target.files[0]); $event.target.value = ''">
                                </label>
                            @endif
                            <div class="ps-uploading" x-show="uploading" x-cloak>
                                <span class="ps-uploading-bar"><span :style="'width:' + progress + '%'"></span></span>
                                <span x-text="progress + '%'"></span>
                            </div>
                        </div>
                        @error('image')<p class="cb-err ps-image-err">{{ $message }}</p>@enderror
                    </section>

                    @if(! $imageUrl && filled($draft['image_prompt'] ?? null))
                        <div class="ps-prompt">
                            <div class="lv-copy-head">
                                <span><i class="fas fa-palette"></i> {{ __('Image prompt') }}</span>
                                <span class="ps-prompt-tools">
                                    <button type="button" class="sharing-copy-btn" :class="copied === 'prompt' && 'is-copied'" @click="copy($wire.draft.image_prompt, 'prompt')">
                                        <i class="fas" :class="copied === 'prompt' ? 'fa-check' : 'fa-copy'"></i>
                                        <span x-text="copied === 'prompt' ? @js(__('Copied')) : @js(__('Copy'))"></span>
                                    </button>
                                    <a href="https://chatgpt.com/" target="_blank" rel="noopener" class="sharing-copy-btn"><i class="fas fa-arrow-up-right-from-square"></i> ChatGPT</a>
                                </span>
                            </div>
                            <div class="lv-copy-text" dir="ltr">{{ $draft['image_prompt'] }}</div>
                        </div>
                    @endif

                    @if($panelStage === 'review' && $post && $post->reviewNoteList() !== [])
                        <section class="ps-checks" aria-labelledby="ps-checks-title">
                            <h3 id="ps-checks-title" class="lv-section-title"><i class="fas fa-list-check"></i> {{ __('Check before approving') }}</h3>
                            <ul>
                                @foreach($post->reviewNoteList() as $note)
                                    <li wire:key="ps-check-{{ $loop->index }}" dir="auto">{{ $note }}</li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    <div class="lv-fields ps-fields">
                        <label class="lv-field lv-field--wide">
                            <span class="ps-label">{{ __('Hook') }}
                                <em class="ps-counter" :class="($wire.draft.hook || '').length > {{ \App\Livewire\Admin\Posts::FOLD }} && 'is-over'"
                                    x-text="($wire.draft.hook || '').length + ' / {{ \App\Livewire\Admin\Posts::FOLD }}'"></em>
                            </span>
                            <textarea wire:model="draft.hook" rows="2" class="cb-input" dir="auto"></textarea>
                            @error('draft.hook')<em class="cb-err">{{ $message }}</em>@enderror
                        </label>
                        <label class="lv-field lv-field--wide">
                            <span>{{ __('Post body') }}</span>
                            <textarea wire:model="draft.body" rows="9" class="cb-input" dir="auto"></textarea>
                            @error('draft.body')<em class="cb-err">{{ $message }}</em>@enderror
                        </label>
                        <label class="lv-field lv-field--wide">
                            <span>{{ __('Call to action') }}</span>
                            <textarea wire:model="draft.cta" rows="2" class="cb-input" dir="auto"></textarea>
                            @error('draft.cta')<em class="cb-err">{{ $message }}</em>@enderror
                        </label>
                        <label class="lv-field lv-field--wide">
                            <span>{{ __('Hashtags') }}</span>
                            <input type="text" wire:model="draft.hashtags" class="cb-input" dir="auto">
                        </label>
                        <label class="lv-field">
                            <span>{{ __('Category') }}</span>
                            <x-select wire:model="draft.category" aria-label="{{ __('Category') }}">
                                <option value="">{{ __('Uncategorized') }}</option>
                                @foreach($categoryList as $key => $meta)
                                    <option value="{{ $key }}" wire:key="ps-draft-cat-{{ $key }}">{{ __($meta['label']) }}</option>
                                @endforeach
                            </x-select>
                        </label>
                        <label class="lv-field">
                            <span>{{ __('Post length') }}</span>
                            <x-select wire:model="draft.length" aria-label="{{ __('Post length') }}">
                                <option value="short">{{ __('Short post') }}</option>
                                <option value="long">{{ __('Long post') }}</option>
                            </x-select>
                        </label>
                        <label class="lv-field lv-field--wide">
                            <span>{{ __('Internal title') }}</span>
                            <input type="text" wire:model="draft.title" class="cb-input" dir="auto">
                            @error('draft.title')<em class="cb-err">{{ $message }}</em>@enderror
                        </label>

                        @if($this->draftTilawa)
                            <div class="lv-field lv-field--wide">
                                <span>{{ __('Recitation') }}</span>
                                <div class="ps-tilawa">
                                    <img src="{{ $this->draftTilawa->cover_url }}" alt="">
                                    <span class="ps-tilawa-text">
                                        <strong>{{ $this->draftTilawa->title_ar }}</strong>
                                        <small>{{ $this->draftTilawa->qari?->name }}</small>
                                    </span>
                                    <button type="button" class="btn-icon" wire:click="$set('draft.tilawa_id', null)" title="{{ __('Remove') }}" aria-label="{{ __('Remove') }}"><i class="fas fa-xmark"></i></button>
                                </div>
                            </div>
                        @endif

                        <details class="lv-field lv-field--wide ps-more">
                            <summary>{{ __('Image and checks') }}</summary>
                            <div class="ps-more-body">
                                <label class="lv-field">
                                    <span>{{ __('Image prompt') }}</span>
                                    <textarea wire:model="draft.image_prompt" rows="3" class="cb-input" dir="ltr"></textarea>
                                </label>
                                <label class="lv-field">
                                    <span>{{ __('Alt text') }}</span>
                                    <input type="text" wire:model="draft.alt_text" class="cb-input" dir="auto">
                                </label>
                                <label class="lv-field">
                                    <span>{{ __('Facts to check') }}</span>
                                    <textarea wire:model="draft.review_notes" rows="3" class="cb-input" dir="auto"></textarea>
                                </label>
                            </div>
                        </details>

                        @if(! $composing)
                            <label class="lv-field lv-field--wide">
                                <span>{{ __('What did you fix? The writer learns from it.') }}</span>
                                <input type="text" wire:model="draft.lesson" class="cb-input" dir="auto">
                            </label>
                        @endif
                    </div>

                    <div class="cb-panel-moves ps-moves">
                        @if($composing)
                            <button type="button" class="btn btn-primary" wire:click="save" wire:loading.attr="disabled" wire:target="save,image">
                                <i class="fas fa-floppy-disk"></i> {{ __('Save in Write') }}
                            </button>
                            <button type="button" class="btn btn-ghost" wire:click="save(true)" wire:loading.attr="disabled" wire:target="save,image">
                                <i class="fas fa-eye"></i> {{ __('Save and send to Review') }}
                            </button>
                        @elseif($editing)
                            <button type="button" class="btn btn-primary" wire:click="save" wire:loading.attr="disabled" wire:target="save,image">
                                <i class="fas fa-floppy-disk"></i> {{ __('Save') }}
                            </button>
                            <button type="button" class="btn btn-ghost" wire:click="stopEditing">{{ __('Cancel') }}</button>
                        @elseif($panelStage === 'make')
                            <button type="button" class="btn btn-primary" wire:click="save(true)" wire:loading.attr="disabled" wire:target="save,image">
                                <i class="fas fa-eye"></i> {{ __('Save and send to Review') }}
                            </button>
                            <button type="button" class="btn btn-ghost" wire:click="save" wire:loading.attr="disabled" wire:target="save,image">
                                <i class="fas fa-floppy-disk"></i> {{ __('Save') }}
                            </button>
                            <button type="button" class="btn btn-ghost cb-danger ps-move-end" wire:click="confirmDiscard({{ $item->id }})">
                                <i class="fas fa-trash-can"></i> {{ __('Delete') }}
                            </button>
                        @else
                            <button type="button" class="btn btn-primary" wire:click="saveAndApprove" wire:loading.attr="disabled" wire:target="saveAndApprove,save,image">
                                <i class="fas fa-check"></i> {{ __('Approve') }}
                            </button>
                            <button type="button" class="btn btn-ghost" wire:click="save" wire:loading.attr="disabled" wire:target="saveAndApprove,save,image">
                                <i class="fas fa-floppy-disk"></i> {{ __('Save') }}
                            </button>
                            <button type="button" class="btn btn-ghost" wire:click="backToWrite({{ $item->id }})" wire:loading.attr="disabled" wire:target="backToWrite">
                                <i class="fas fa-rotate-left"></i> {{ __('Back to Write') }}
                            </button>
                            <button type="button" class="btn btn-ghost cb-danger ps-move-end" wire:click="confirmDiscard({{ $item->id }})">
                                <i class="fas fa-trash-can"></i> {{ __('Delete') }}
                            </button>
                        @endif
                    </div>
                @else
                    {{-- Approved: post it, then follow it --}}
                    @php($copy = $desk->copy($post))
                    <section class="ps-fb ps-fb--still" x-data="{ open: false }">
                        <div class="ps-fb-head">
                            <span class="ps-fb-avatar"><x-brand.mark :size="22" /></span>
                            <span class="ps-fb-page"><strong>{{ config('app.name') }}</strong><small><i class="fas fa-earth-africa"></i></small></span>
                        </div>
                        <div class="ps-fb-text" dir="auto">@if(mb_strlen($copy['facebook']) > \App\Livewire\Admin\Posts::FOLD)<span x-show="! open">{{ rtrim(mb_substr($copy['facebook'], 0, \App\Livewire\Admin\Posts::FOLD)) }}… <button type="button" class="ps-fb-more" @click="open = true">{{ __('See more') }}</button></span><span x-show="open" x-cloak>{{ $copy['facebook'] }}</span>@else{{ $copy['facebook'] }}@endif</div>
                        @if($post->hasImage())
                            <div class="ps-fb-image has-image"><img src="{{ route('admin.social.poster', $post) }}?v={{ $post->imageVersion() }}" alt="{{ $post->alt_text }}"></div>
                        @endif
                    </section>

                    @if($item->stage === 'failed' && $post->publish_error)
                        <div class="alert alert-error">{{ \Illuminate\Support\Str::limit($post->publish_error, 400) }}</div>
                    @endif

                    @php($slot = $this->plannedSlots->get($item->id))
                    @php($slotShown = $slot && $item->stage === 'ready' && ! $item->deliveryTo('facebook')?->isBeingSent())
                    @if($slotShown)
                        @include('livewire.admin.partials.slot-box', ['postNow' => 'confirmPublish'])
                    @endif

                    @php($filePath = $desk->imagePath($post))
                    @if($filePath)
                        <div class="lv-files">
                            <a href="{{ route('admin.social.poster.download', $post) }}" class="btn btn-ghost btn-sm"><i class="fas fa-download"></i> {{ __('Download image') }}</a>
                            @if(PHP_OS_FAMILY !== 'Linux')
                                <button type="button" class="btn btn-ghost btn-sm" wire:click.renderless="revealImage({{ $item->id }})"><i class="fas fa-folder-open"></i> {{ __('Show in folder') }}</button>
                            @endif
                            <button type="button" class="btn btn-ghost btn-sm" @click="copy(@js($filePath), 'path')">
                                <i class="fas" :class="copied === 'path' ? 'fa-check' : 'fa-copy'"></i>
                                <span x-text="copied === 'path' ? @js(__('Path copied')) : @js(__('Copy file path'))"></span>
                            </button>
                        </div>
                    @endif

                    @php($channelKeys = $this->channels->pluck('key')->all())
                    <section class="lv-copy" aria-labelledby="ps-copy-title">
                        <h3 id="ps-copy-title" class="lv-section-title"><i class="fas fa-align-right"></i> {{ __('Texts to paste') }}</h3>
                        @foreach(array_filter([
                            'fb-text' => in_array('facebook', $channelKeys, true) ? ['fa-brands fa-facebook', __('Facebook post'), $copy['facebook']] : null,
                            'ig-text' => in_array('instagram', $channelKeys, true) ? ['fa-brands fa-instagram', __('Instagram caption'), $copy['instagram']] : null,
                            'alt-text' => filled($post->alt_text) ? ['fas fa-universal-access', __('Alt text'), (string) $post->alt_text] : null,
                        ]) as $key => [$icon, $label, $text])
                            <div class="lv-copy-field" wire:key="ps-copy-{{ $key }}">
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
                    <section class="cb-deliveries" aria-labelledby="ps-channels-title">
                        <h3 id="ps-channels-title">{{ __('Channels') }}</h3>
                        @forelse($this->channels as $channel)
                            @php($delivery = $item->deliveryTo($channel->key))
                            @php($channelState = $item->channelState($channel->key))
                            <div class="cb-ch is-{{ $channelState }}" wire:key="ps-ch-{{ $item->id }}-{{ $channel->key }}">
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
                                        @if($channel->key === 'facebook' && $this->canDeleteFromFacebook($item))
                                            <button type="button" class="btn btn-ghost btn-sm cb-danger" wire:click="confirmFacebookDelete({{ $item->id }})">
                                                <i class="fas fa-trash-can"></i> {{ __('Delete from Facebook') }}
                                            </button>
                                        @endif
                                        @if(! ($channel->key === 'facebook' && $post->isLive()))
                                            <button type="button" class="btn-icon" wire:click="unmarkPosted('{{ $channel->key }}')" title="{{ __('Undo') }}" aria-label="{{ __('Undo') }}"><i class="fas fa-rotate-left"></i></button>
                                        @endif
                                    </div>
                                    @error("links.{$channel->key}")<p class="cb-err">{{ $message }}</p>@enderror
                                @else
                                    @if($channel->key === 'facebook' && $this->facebookConnected && ! $slotShown)
                                        <button type="button" class="btn btn-primary btn-sm ps-publish" wire:click="confirmPublish({{ $item->id }})">
                                            <i class="fas fa-paper-plane"></i> {{ $item->stage === 'failed' ? __('Try publishing again') : __('Publish on the page now') }}
                                        </button>
                                    @endif
                                    @if(isset($uploadLinks[$channel->key]))
                                        <a href="{{ $uploadLinks[$channel->key] }}" target="_blank" rel="noopener" class="cb-ch-link"><i class="fas fa-arrow-up-from-bracket"></i> {{ __('Open the page') }}</a>
                                    @endif
                                    <div class="cb-ch-form">
                                        <input type="url" wire:model="links.{{ $channel->key }}" placeholder="{{ __('Link to the post (optional)') }}" class="cb-input" aria-label="{{ __('Link') }}">
                                        <x-date-time wire:model="times.{{ $channel->key }}" :timezone="$timezone" aria-label="{{ __('Goes live at') }}" />
                                        <div class="cb-ch-buttons">
                                            <button type="button" class="btn {{ $channel->key === 'facebook' && $this->facebookConnected ? 'btn-ghost' : 'btn-primary' }} btn-sm" wire:click="markPosted('{{ $channel->key }}', false)" wire:loading.attr="disabled" wire:target="markPosted">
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

                    <div class="cb-panel-moves">
                        @if($item->stage === 'ready' || $item->stage === 'failed')
                            <button type="button" class="btn btn-ghost" wire:click="editApproved"><i class="fas fa-pen"></i> {{ __('Edit') }}</button>
                        @endif
                        @if(app(\App\Services\ContentActions::class)->canSendBack($item))
                            <button type="button" class="btn btn-ghost" wire:click="backToReview({{ $item->id }})" wire:loading.attr="disabled" wire:target="backToReview">
                                <i class="fas fa-eye"></i> {{ __('Back to Review') }}
                            </button>
                        @endif
                    </div>
                @endif

                @if($post)
                    <dl class="cb-facts">
                        <div><dt>{{ __('Category') }}</dt><dd>{{ __($post->categoryPresentation()['label']) }}</dd></div>
                        <div><dt>{{ __('Length') }}</dt><dd>{{ trans_choice('{1} One character|[2,*] :count characters', \App\Livewire\Admin\Posts::length($post)) }}</dd></div>
                        @if($post->tilawa)
                            <div><dt>{{ __('Recitation') }}</dt><dd><a href="{{ route('admin.recitations.show', $post->tilawa) }}">{{ $post->tilawa->title_ar }}</a></dd></div>
                        @endif
                        <div><dt>{{ __('Written') }}</dt><dd>{{ $post->created_at?->diffForHumans() }}</dd></div>
                        @if($item->approved_at)<div><dt>{{ __('Approved') }}</dt><dd>{{ $item->approved_at->diffForHumans() }}</dd></div>@endif
                    </dl>
                @endif
            </div>
        </aside>
    @endif

    {{-- Review reader: read each post and decide, one after another --}}
    @if($this->readerItem)
        @php($reading = $this->readerItem)
        @php($readingPost = $reading->subject)
        @php($position = array_search($reading->id, $this->reviewIds, true))
        @php($readingCat = $readingPost->categoryPresentation())
        <div class="sh-player ps-reader" role="dialog" aria-modal="true" aria-labelledby="ps-reader-title" wire:key="ps-reader" data-item="{{ $reading->id }}"
             x-data="{
                 armed: false,
                 timer: null,
                 item() { return Number($root.dataset.item) },
                 arm() {
                     if (this.armed) { clearTimeout(this.timer); this.armed = false; $wire.readerDiscard(this.item()); return }
                     this.armed = true;
                     this.timer = setTimeout(() => this.armed = false, 3000);
                 },
                 key(event) {
                     if (event.target.closest('input, textarea, select, [contenteditable]') || event.ctrlKey || event.metaKey || event.altKey) return;
                     const rtl = document.documentElement.dir === 'rtl';
                     switch (event.code) {
                         case 'Escape': $wire.closeReader(); break;
                         case 'KeyA': $wire.readerApprove(this.item()); break;
                         case 'KeyE': $wire.readerEdit(this.item()); break;
                         case 'KeyW': $wire.readerBackToWrite(this.item()); break;
                         case 'KeyD': this.arm(); break;
                         case 'KeyN': $wire.readNext(); break;
                         case 'KeyP': $wire.readPrevious(); break;
                         case 'ArrowLeft': rtl ? $wire.readNext() : $wire.readPrevious(); break;
                         case 'ArrowRight': rtl ? $wire.readPrevious() : $wire.readNext(); break;
                         default: return;
                     }
                     event.preventDefault();
                 },
             }"
             @keydown.window="key($event)">
            <div class="sh-player-backdrop" wire:click="closeReader"></div>
            <div class="sh-player-stage ps-reader-stage">
                <div class="ps-reader-post" wire:key="ps-reader-post-{{ $reading->id }}">
                    <section class="ps-fb ps-fb--still">
                        <div class="ps-fb-head">
                            <span class="ps-fb-avatar"><x-brand.mark :size="22" /></span>
                            <span class="ps-fb-page"><strong>{{ config('app.name') }}</strong><small><i class="fas fa-earth-africa"></i></small></span>
                        </div>
                        @php($readingText = $readingPost->publishText())
                        <div class="ps-fb-text" dir="auto"><span class="ps-fold-before">{{ mb_substr($readingText, 0, \App\Livewire\Admin\Posts::FOLD) }}</span>@if(mb_strlen($readingText) > \App\Livewire\Admin\Posts::FOLD)<span class="ps-fold-mark" title="{{ __('See more') }}" aria-hidden="true"></span>{{ mb_substr($readingText, \App\Livewire\Admin\Posts::FOLD) }}@endif</div>
                        @if($readingPost->hasImage())
                            <div class="ps-fb-image has-image"><img src="{{ route('admin.social.poster', $readingPost) }}?v={{ $readingPost->imageVersion() }}" alt="{{ $readingPost->alt_text }}"></div>
                        @else
                            <div class="ps-fb-image ps-fb-image--none"><i class="fas fa-image"></i> {{ __('No image') }}</div>
                        @endif
                    </section>
                </div>

                <div class="sh-player-side">
                    <div class="sh-player-top">
                        <span class="sh-player-count">{{ ($position === false ? 0 : $position) + 1 }} / {{ count($this->reviewIds) }}</span>
                        <button type="button" class="sh-player-close" wire:click="closeReader" aria-label="{{ __('Close') }}"><i class="fas fa-xmark"></i></button>
                    </div>

                    <h2 id="ps-reader-title">{{ $readingPost->title ?: __('Untitled') }}</h2>
                    <p class="sh-player-sub">
                        <span style="color: {{ $readingCat['color'] }}"><i class="fas {{ $readingCat['icon'] }}"></i> {{ __($readingCat['label']) }}</span>
                        <span>{{ trans_choice('{1} One character|[2,*] :count characters', mb_strlen($readingText)) }}</span>
                        @if(mb_strlen($readingPost->hook) > \App\Livewire\Admin\Posts::FOLD)
                            <span class="ps-warn"><i class="fas fa-triangle-exclamation"></i> {{ __('The hook runs past See more') }}</span>
                        @endif
                    </p>

                    @if($readingPost->reviewNoteList() !== [])
                        <div class="ps-checks ps-checks--dark">
                            <h3 class="lv-section-title"><i class="fas fa-list-check"></i> {{ __('Check before approving') }}</h3>
                            <ul>
                                @foreach($readingPost->reviewNoteList() as $note)
                                    <li wire:key="ps-reader-check-{{ $reading->id }}-{{ $loop->index }}" dir="auto">{{ $note }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="sh-player-moves">
                        <button type="button" class="btn btn-primary" wire:click="readerApprove({{ $reading->id }})" wire:loading.attr="disabled" wire:target="readerApprove,readerDiscard,readerBackToWrite">
                            <i class="fas fa-check"></i> {{ __('Approve') }} <kbd>A</kbd>
                        </button>
                        <button type="button" class="btn btn-ghost" wire:click="readerEdit({{ $reading->id }})">
                            <i class="fas fa-pen"></i> {{ __('Edit') }} <kbd>E</kbd>
                        </button>
                        <button type="button" class="btn btn-ghost" wire:click="readerBackToWrite({{ $reading->id }})" wire:loading.attr="disabled" wire:target="readerApprove,readerDiscard,readerBackToWrite">
                            <i class="fas fa-rotate-left"></i> {{ __('Back to Write') }} <kbd>W</kbd>
                        </button>
                        <button type="button" class="btn btn-ghost sh-discard" :class="armed && 'is-armed'" @click="arm()" wire:loading.attr="disabled" wire:target="readerApprove,readerDiscard,readerBackToWrite">
                            <i class="fas fa-trash-can"></i>
                            <span x-text="armed ? @js(__('Press again to delete')) : @js(__('Delete'))">{{ __('Delete') }}</span>
                            <kbd>D</kbd>
                        </button>
                    </div>

                    <div class="sh-player-nav">
                        <button type="button" wire:click="readPrevious" @disabled(count($this->reviewIds) < 2)>
                            <i class="fas fa-chevron-right sh-flip"></i> {{ __('Previous') }}
                        </button>
                        <button type="button" wire:click="readNext" @disabled(count($this->reviewIds) < 2)>
                            {{ __('Next') }} <i class="fas fa-chevron-left sh-flip"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Write with AI --}}
    @if($showWriter)
        <div class="modal-backdrop" wire:click.self="closeWriter" x-data @keydown.escape.window="$wire.closeWriter()">
            <div class="modal ps-writer" style="max-width:620px">
                <div class="modal-title"><i class="fas fa-wand-magic-sparkles" style="color:var(--gold)"></i> {{ __('Write with AI') }}</div>

                <div class="ps-writer-cats" role="radiogroup" aria-label="{{ __('Category') }}">
                    @foreach(\App\Models\FacebookPost::CATEGORIES as $key => $meta)
                        <label class="ps-writer-cat {{ $writerCategory === $key ? 'is-active' : '' }}" style="--cat: {{ $meta['color'] }}" wire:key="ps-writer-cat-{{ $key }}">
                            <input type="radio" wire:model.live="writerCategory" value="{{ $key }}" class="sr-only">
                            <i class="fas {{ $meta['icon'] }}"></i>
                            <span>{{ __($meta['label']) }}</span>
                        </label>
                    @endforeach
                </div>

                @if($this->writerTilawa)
                    <div class="ps-tilawa">
                        <img src="{{ $this->writerTilawa->cover_url }}" alt="">
                        <span class="ps-tilawa-text">
                            <strong>{{ $this->writerTilawa->title_ar }}</strong>
                            <small>{{ $this->writerTilawa->qari?->name }}</small>
                        </span>
                    </div>
                @endif

                <label class="lv-field ps-writer-topic">
                    <span>{{ __('Topic (optional)') }}</span>
                    <textarea wire:model="writerTopic" rows="3" class="cb-input" dir="auto" placeholder="{{ __('e.g. how Sheikh Al-Husary recorded the first full mushaf') }}"></textarea>
                    @error('writerTopic')<em class="cb-err">{{ $message }}</em>@enderror
                </label>

                <div class="cb-modal-actions">
                    <button type="button" wire:click="closeWriter" class="btn btn-ghost">{{ __('Cancel') }}</button>
                    <button type="button" wire:click="write" class="btn btn-primary" wire:loading.attr="disabled" wire:target="write" @disabled(! $this->writerEnabled)>
                        <span wire:loading.remove wire:target="write"><i class="fas fa-wand-magic-sparkles"></i> {{ __('Write the draft') }}</span>
                        <span wire:loading wire:target="write"><i class="fas fa-spinner fa-spin"></i> {{ __('Writing…') }}</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- The brief the writer follows --}}
    @if($showBrief)
        <div class="modal-backdrop" wire:click.self="closeBrief" x-data @keydown.escape.window="$wire.closeBrief()">
            <div class="modal ps-brief" style="max-width:760px">
                <div class="modal-title"><i class="fas fa-book-open-reader" style="color:var(--gold)"></i> {{ __('Writing brief') }}</div>
                <div class="lv-fields ps-brief-fields">
                    <label class="lv-field lv-field--wide">
                        <span>{{ __('Goal') }}</span>
                        <textarea wire:model="brief.goal" rows="2" class="cb-input" dir="auto"></textarea>
                    </label>
                    <label class="lv-field lv-field--wide">
                        <span>{{ __('Audience') }}</span>
                        <textarea wire:model="brief.audience" rows="2" class="cb-input" dir="auto"></textarea>
                    </label>
                    <label class="lv-field lv-field--wide">
                        <span>{{ __('Tone guidelines') }}</span>
                        <textarea wire:model="brief.tone" rows="5" class="cb-input" dir="auto"></textarea>
                    </label>
                    <label class="lv-field lv-field--wide">
                        <span>{{ __('Core hashtags') }}</span>
                        <input type="text" wire:model="brief.hashtags" class="cb-input" dir="auto">
                    </label>
                    <label class="lv-field lv-field--wide">
                        <span>{{ __('Post writing instructions') }}</span>
                        <textarea wire:model="brief.instructions" rows="6" class="cb-input" dir="auto"></textarea>
                    </label>
                    <label class="lv-field lv-field--wide">
                        <span>{{ __('Lessons from editor corrections') }} <em class="ps-counter">{{ count(array_filter(preg_split('/\R+/u', trim($brief['lessons'] ?? '')) ?: [])) }}/{{ \App\Models\FacebookCampaign::EDIT_LESSON_LIMIT }}</em></span>
                        <textarea wire:model="brief.lessons" rows="6" class="cb-input" dir="auto"></textarea>
                    </label>
                </div>
                <div class="cb-modal-actions">
                    <button type="button" wire:click="closeBrief" class="btn btn-ghost">{{ __('Cancel') }}</button>
                    <button type="button" wire:click="saveBrief" class="btn btn-primary" wire:loading.attr="disabled" wire:target="saveBrief">
                        <i class="fas fa-floppy-disk"></i> {{ __('Save') }}
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- Publish on the page — an in-page confirmation, never the browser's confirm() --}}
    @if($confirmingPublishId !== null)
        <div class="modal-backdrop" wire:click.self="cancelPublish" x-data @keydown.escape.window="$wire.cancelPublish()">
            <div class="modal" style="max-width:480px">
                <div class="modal-title"><i class="fab fa-facebook" style="color:#1877f2"></i> {{ __('Publish on the Facebook page now?') }}</div>
                <p class="cb-modal-text">{{ __('It goes out to the page right away, with its image.') }}</p>
                <div class="cb-modal-actions">
                    <button type="button" wire:click="cancelPublish" class="btn btn-ghost">{{ __('Cancel') }}</button>
                    <button type="button" wire:click="publishNow" class="btn btn-primary" wire:loading.attr="disabled" wire:target="publishNow">
                        <span wire:loading.remove wire:target="publishNow"><i class="fas fa-paper-plane"></i> {{ __('Publish') }}</span>
                        <span wire:loading wire:target="publishNow"><i class="fas fa-spinner fa-spin"></i> {{ __('Publishing…') }}</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    @include('livewire.admin.partials.facebook-delete-dialog')

    {{-- Delete confirmation — an in-page modal, never the browser's confirm() --}}
    @if($confirmingDiscardId !== null)
        <div class="modal-backdrop" wire:click.self="cancelDiscard" x-data @keydown.escape.window="$wire.cancelDiscard()">
            <div class="modal" style="max-width:480px">
                <div class="modal-title"><i class="fas fa-trash-can" style="color:var(--red)"></i> {{ __('Delete this post?') }}</div>
                <p class="cb-modal-text">{{ __('The post and the image uploaded for it are deleted for good.') }}</p>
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
