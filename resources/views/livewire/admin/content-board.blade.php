<div class="cb {{ $type ? 'cb--'.$type : 'cb--all' }}">

    {{-- Stage tabs --}}
    <div class="cb-bar">
        <nav class="cb-stages" role="tablist" aria-label="{{ __('Stages') }}">
            @foreach($stages as $key)
                <button type="button" role="tab" wire:key="stage-{{ $key }}"
                        wire:click="selectStage('{{ $key }}')"
                        aria-selected="{{ $stage === $key ? 'true' : 'false' }}"
                        class="cb-stage cb-stage--{{ $key }} {{ $stage === $key ? 'is-active' : '' }}">
                    <i class="{{ \App\Models\ContentItem::STAGE_ICONS[$key] }}"></i>
                    <span>{{ \App\Models\ContentItem::stageName($key) }}</span>
                    <span class="cb-count">{{ $this->stageCounts[$key] ?? 0 }}</span>
                </button>
            @endforeach
        </nav>

        <div class="cb-tools">
            <label class="cb-search">
                <i class="fas fa-magnifying-glass"></i>
                <input type="search" wire:model.live.debounce.350ms="search" placeholder="{{ __('Search by title or qari') }}" aria-label="{{ __('Search') }}">
            </label>
            @if($this->qaris->isNotEmpty())
                <x-select wire:model.live="qari" class="cb-select" aria-label="{{ __('Qari') }}">
                    <option value="">{{ __('All qaris') }}</option>
                    @foreach($this->qaris as $q)
                        <option value="{{ $q->id }}" wire:key="qari-opt-{{ $q->id }}">{{ $q->name }}</option>
                    @endforeach
                </x-select>
            @endif
        </div>
    </div>

    @if($type === null)
        <div class="cb-kinds">
            @foreach(['' => __('Everything'), 'long_video' => __('Long videos'), 'short' => __('Shorts'), 'post' => __('Posts')] as $key => $label)
                <button type="button" wire:key="kind-{{ $key ?: 'all' }}" wire:click="selectKind('{{ $key }}')"
                        class="cb-kind {{ $kind === $key ? 'is-active' : '' }}">
                    @if($key)<i class="{{ \App\Models\ContentItem::TYPE_ICONS[$key] }}"></i>@endif
                    {{ $label }}
                </button>
            @endforeach
        </div>
    @endif

    {{-- Cards --}}
    @php($visible = $this->items->take($limit))
    @if($visible->isEmpty())
        <div class="cb-empty">
            <i class="{{ \App\Models\ContentItem::STAGE_ICONS[$stage] ?? 'fa-solid fa-inbox' }}"></i>
            <p>{{ __('Nothing here right now.') }}</p>
        </div>
    @else
        <div class="cb-grid" wire:loading.class="is-loading" wire:target="selectStage,selectKind,search,qari">
            @foreach($visible as $item)
                @php($thumb = $item->thumbnailUrl())
                <article wire:key="card-{{ $item->id }}" class="cb-card cb-card--{{ $item->type }} {{ $openId === $item->id ? 'is-open' : '' }}">
                    <button type="button" class="cb-thumb" wire:click="open({{ $item->id }})" aria-label="{{ __('Open') }}: {{ $item->title }}">
                        @if($thumb)
                            <img src="{{ $thumb }}" alt="" loading="lazy">
                        @else
                            <span class="cb-thumb-ph"><i class="{{ \App\Models\ContentItem::TYPE_ICONS[$item->type] }}"></i></span>
                        @endif
                        @if($type === null)
                            <span class="cb-type"><i class="{{ \App\Models\ContentItem::TYPE_ICONS[$item->type] }}"></i> {{ $item->typeLabel() }}</span>
                        @endif
                        @if($item->subject instanceof \App\Models\VideoClip && $item->subject->duration)
                            <span class="cb-dur">{{ gmdate('i:s', $item->subject->duration) }}</span>
                        @endif
                    </button>

                    <div class="cb-body">
                        <h3 class="cb-title" title="{{ $item->title }}">{{ $item->title ?: __('Untitled') }}</h3>
                        <div class="cb-meta">
                            @if($item->qari)<span>{{ $item->qari->name }}</span>@endif
                            @if($item->stage_changed_at)<span>{{ $item->stage_changed_at->diffForHumans() }}</span>@endif
                        </div>

                        <div class="cb-channels">
                            @foreach($this->channels->filter(fn ($channel) => $channel->accepts($item->type)) as $channel)
                                @php($state = $item->channelState($channel->key))
                                <span class="cb-chip is-{{ $state }}" title="{{ $channel->name }}" wire:key="chip-{{ $item->id }}-{{ $channel->key }}">
                                    <i class="{{ $channel->icon() }}"></i>
                                </span>
                            @endforeach
                        </div>
                    </div>

                    <div class="cb-actions">
                        @if($item->stage === 'review')
                            <button type="button" class="btn btn-primary btn-sm" wire:click="approve({{ $item->id }})" wire:loading.attr="disabled" wire:target="approve({{ $item->id }})">
                                <i class="fas fa-check"></i> {{ __('Approve') }}
                            </button>
                        @elseif(in_array($item->stage, ['ready', 'scheduled'], true))
                            <button type="button" class="btn btn-primary btn-sm" wire:click="open({{ $item->id }})">
                                <i class="fas fa-paper-plane"></i> {{ __('Post') }}
                            </button>
                        @else
                            <button type="button" class="btn btn-ghost btn-sm" wire:click="open({{ $item->id }})">
                                <i class="fas fa-up-right-and-down-left-from-center"></i> {{ __('Open') }}
                            </button>
                        @endif
                        <a href="{{ $item->editorUrl() }}" class="btn-icon" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"><i class="fas fa-pen"></i></a>
                        @if($item->tilawa_id)
                            <a href="{{ route('admin.recitations.show', $item->tilawa_id) }}" class="btn-icon" title="{{ __('Recitation tree') }}" aria-label="{{ __('Recitation tree') }}"><i class="fas fa-sitemap"></i></a>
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

    {{-- Side panel --}}
    @if($this->openItem && $this->panel)
        @php($item = $this->openItem)
        @php($subject = $item->subject)
        <div class="cb-panel-backdrop" wire:click="close" x-data @keydown.escape.window="$wire.close()"></div>
        <aside class="cb-panel" role="dialog" aria-modal="true" aria-labelledby="cb-panel-title" wire:key="panel-{{ $item->id }}">
            <header class="cb-panel-head">
                <span class="cb-pill cb-pill--{{ $item->stage }}"><i class="{{ \App\Models\ContentItem::STAGE_ICONS[$item->stage] }}"></i> {{ $item->stageLabel() }}</span>
                <h2 id="cb-panel-title">{{ $item->title ?: __('Untitled') }}</h2>
                <button type="button" class="btn-icon" wire:click="close" aria-label="{{ __('Close') }}"><i class="fas fa-xmark"></i></button>
            </header>

            <div class="cb-panel-body">
                <div class="cb-preview cb-preview--{{ $item->type }}">
                    @if($subject instanceof \App\Models\Tilawa && $subject->brand_video_url)
                        <video src="{{ $subject->brand_video_url }}" poster="{{ $item->thumbnailUrl() }}" controls preload="none"></video>
                    @elseif($subject instanceof \App\Models\VideoClip && $subject->output_url)
                        <video src="{{ $subject->output_url }}" poster="{{ $subject->poster_url }}" controls preload="none"></video>
                    @elseif($item->thumbnailUrl())
                        <img src="{{ $item->thumbnailUrl() }}" alt="">
                    @else
                        <span class="cb-thumb-ph"><i class="{{ \App\Models\ContentItem::TYPE_ICONS[$item->type] }}"></i></span>
                    @endif
                </div>

                @if($subject instanceof \App\Models\FacebookPost)
                    <div class="cb-text">{{ $subject->fullText() }}</div>
                @endif
                @if($subject instanceof \App\Models\Tilawa && $subject->brand_error && $item->stage === 'failed')
                    <div class="alert alert-error">{{ \Illuminate\Support\Str::limit($subject->brand_error, 300) }}</div>
                @elseif($subject instanceof \App\Models\VideoClip && $subject->error && $item->stage === 'failed')
                    <div class="alert alert-error">{{ \Illuminate\Support\Str::limit($subject->error, 300) }}</div>
                @elseif($subject instanceof \App\Models\FacebookPost && $subject->publish_error)
                    <div class="alert alert-error">{{ \Illuminate\Support\Str::limit($subject->publish_error, 300) }}</div>
                @endif

                <dl class="cb-facts">
                    <div><dt>{{ __('Type') }}</dt><dd><i class="{{ \App\Models\ContentItem::TYPE_ICONS[$item->type] }}"></i> {{ $item->typeLabel() }}</dd></div>
                    @if($item->qari)<div><dt>{{ __('Qari') }}</dt><dd>{{ $item->qari->name }}</dd></div>@endif
                    @if($item->tilawa)
                        <div><dt>{{ __('Recitation') }}</dt><dd><a href="{{ route('admin.recitations.show', $item->tilawa) }}">{{ $item->tilawa->title_ar }}</a></dd></div>
                    @endif
                    @if($item->approved_at)<div><dt>{{ __('Approved') }}</dt><dd>{{ $item->approved_at->diffForHumans() }}</dd></div>@endif
                </dl>

                <div class="cb-panel-moves">
                    @if($this->panel['canApprove'])
                        <button type="button" class="btn btn-primary" wire:click="approve({{ $item->id }})" wire:loading.attr="disabled" wire:target="approve">
                            <i class="fas fa-check"></i> {{ __('Approve') }}
                        </button>
                    @endif
                    @if($this->panel['canSendBack'])
                        <button type="button" class="btn btn-ghost" wire:click="sendBack({{ $item->id }})" wire:loading.attr="disabled" wire:target="sendBack">
                            <i class="fas fa-rotate-left"></i> {{ $item->type === 'long_video' ? __('Back to the card') : __('Back to review') }}
                        </button>
                    @endif
                    <a href="{{ $item->editorUrl() }}" class="btn btn-ghost"><i class="fas fa-pen"></i> {{ __('Edit') }}</a>
                    @if($subject instanceof \App\Models\VideoClip && in_array($item->stage, ['review', 'failed', 'make'], true))
                        <button type="button" class="btn btn-ghost cb-danger" wire:click="confirmDiscard({{ $item->id }})">
                            <i class="fas fa-trash"></i> {{ __('Discard') }}
                        </button>
                    @endif
                </div>

                <section class="cb-deliveries" aria-labelledby="cb-deliveries-title">
                    <h3 id="cb-deliveries-title">{{ __('Channels') }}</h3>
                    @forelse($this->panel['channels'] as $row)
                        @php($channel = $row['channel'])
                        @php($delivery = $row['delivery'])
                        <div class="cb-ch is-{{ $row['state'] }}" wire:key="ch-{{ $item->id }}-{{ $channel->key }}">
                            <div class="cb-ch-head">
                                <i class="{{ $channel->icon() }}"></i>
                                <strong>{{ $channel->name }}</strong>
                                <span class="cb-ch-state">
                                    @switch($row['state'])
                                        @case('live') {{ __('Published') }} @break
                                        @case('scheduled') {{ $delivery?->isPosted() ? __('Scheduled on the platform') : __('Booked') }} @break
                                        @case('failed') {{ __('Failed') }} @break
                                        @default {{ __('Not posted') }}
                                    @endswitch
                                </span>
                            </div>

                            @if($delivery && $delivery->goesOutAt())
                                <div class="cb-ch-when">
                                    <i class="far fa-clock"></i>
                                    {{ $delivery->goesOutAt()->timezone(\App\Livewire\Admin\ContentBoard::scheduleTimezone())->translatedFormat('D j M, H:i') }}
                                </div>
                            @endif

                            @if($delivery?->isPosted())
                                <div class="cb-ch-row">
                                    @if($delivery->external_url)
                                        <a href="{{ $delivery->external_url }}" target="_blank" rel="noopener" class="cb-ch-link"><i class="fas fa-arrow-up-right-from-square"></i> {{ __('Open the post') }}</a>
                                    @elseif($row['recordable'])
                                        <input type="url" wire:model="links.{{ $channel->key }}" placeholder="{{ __('Paste the link') }}" class="cb-input" aria-label="{{ __('Link') }}">
                                        <button type="button" class="btn btn-ghost btn-sm" wire:click="saveLink('{{ $channel->key }}')">{{ __('Save') }}</button>
                                    @endif
                                    @if($row['recordable'])
                                        <button type="button" class="btn-icon" wire:click="unmarkPosted('{{ $channel->key }}')" title="{{ __('Undo') }}" aria-label="{{ __('Undo') }}"><i class="fas fa-rotate-left"></i></button>
                                    @endif
                                </div>
                                @error("links.{$channel->key}")<p class="cb-err">{{ $message }}</p>@enderror
                            @elseif($row['recordable'])
                                <div class="cb-ch-form">
                                    <input type="url" wire:model="links.{{ $channel->key }}" placeholder="{{ __('Link to the post (optional)') }}" class="cb-input" aria-label="{{ __('Link') }}">
                                    <input type="datetime-local" wire:model="times.{{ $channel->key }}" class="cb-input" aria-label="{{ __('Goes live at') }}">
                                    <div class="cb-ch-buttons">
                                        <button type="button" class="btn btn-primary btn-sm" wire:click="markPosted('{{ $channel->key }}')" wire:loading.attr="disabled" wire:target="markPosted('{{ $channel->key }}')">
                                            <i class="fas fa-check"></i> {{ __('Mark as posted') }}
                                        </button>
                                        <button type="button" class="btn btn-ghost btn-sm" wire:click="book('{{ $channel->key }}')" wire:loading.attr="disabled" wire:target="book('{{ $channel->key }}')">
                                            <i class="far fa-calendar-plus"></i> {{ __('Book the slot') }}
                                        </button>
                                        @if($delivery && $delivery->scheduled_at)
                                            <button type="button" class="btn-icon" wire:click="unmarkPosted('{{ $channel->key }}')" title="{{ __('Cancel the booking') }}" aria-label="{{ __('Cancel the booking') }}"><i class="fas fa-xmark"></i></button>
                                        @endif
                                    </div>
                                </div>
                                @error("links.{$channel->key}")<p class="cb-err">{{ $message }}</p>@enderror
                                @error("times.{$channel->key}")<p class="cb-err">{{ $message }}</p>@enderror
                            @elseif($subject instanceof \App\Models\FacebookPost && $channel->key === 'facebook')
                                <p class="cb-ch-note">{{ __('Posts on its own at its slot.') }}</p>
                            @else
                                <p class="cb-ch-note">{{ __('Approve it first.') }}</p>
                            @endif
                        </div>
                    @empty
                        <p class="cb-ch-note">{{ __('No active channel takes this type yet.') }}</p>
                    @endforelse
                </section>
            </div>
        </aside>
    @endif

    {{-- Discard confirmation — an in-page modal, never the browser's confirm() --}}
    @if($confirmingDiscardId !== null)
        <div class="modal-backdrop" wire:click.self="cancelDiscard" x-data @keydown.escape.window="$wire.cancelDiscard()">
            <div class="modal" style="max-width:480px">
                <div class="modal-title"><i class="fas fa-trash" style="color:var(--red)"></i> {{ __('Discard this short?') }}</div>
                <p class="cb-modal-text">{{ __('The rendered video is deleted. The recitation stays as it is.') }}</p>
                <div class="cb-modal-actions">
                    <button type="button" wire:click="cancelDiscard" class="btn btn-ghost">{{ __('Cancel') }}</button>
                    <button type="button" wire:click="discard" class="btn btn-danger" wire:loading.attr="disabled" wire:target="discard">
                        <i class="fas fa-trash"></i> {{ __('Discard') }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
