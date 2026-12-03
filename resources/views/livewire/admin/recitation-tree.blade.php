<div class="rt" @if(collect($this->branches)->flatten()->contains(fn ($item) => $item->stage === 'make')) wire:poll.10s @endif>
    @php($tilawa = $this->tilawa)

    {{-- Root: the raw recitation, live on the site --}}
    <section class="rt-root">
        <img class="rt-root-cover" src="{{ $tilawa->cover_url }}" alt="">
        <div class="rt-root-main">
            <h2 class="rt-root-title">{{ $tilawa->title_ar }}</h2>
            <div class="rt-root-meta">
                @if($tilawa->qari)<span><i class="fas fa-microphone-lines"></i> {{ $tilawa->qari->name }}</span>@endif
                @if($tilawa->surah_label)<span><i class="fas fa-book-quran"></i> {{ $tilawa->surah_label }}</span>@endif
                @if($tilawa->duration)<span><i class="far fa-clock"></i> {{ $tilawa->formatted_duration }}</span>@endif
                <span><i class="fas fa-headphones"></i> {{ number_format((int) $tilawa->plays_count) }}</span>
            </div>
            <div class="rt-root-site">
                <span class="cb-chip is-{{ $tilawa->status === 'active' ? 'live' : 'idle' }}"><i class="fa-solid fa-globe"></i></span>
                @if($tilawa->status === 'active')
                    <span>{{ __('Live on mojawad.com') }}</span>
                    <a href="{{ route('tilawa.show', $tilawa) }}" target="_blank" rel="noopener" class="rt-link">{{ __('Open') }} <i class="fas fa-arrow-up-right-from-square"></i></a>
                @elseif($tilawa->review_status === 'pending')
                    <span>{{ __('Waiting for approval before it shows on the site') }}</span>
                @else
                    <span>{{ __('Hidden from the site') }}</span>
                @endif
            </div>
        </div>
        <a href="{{ route('admin.tilawat.edit', $tilawa) }}" class="btn btn-ghost btn-sm"><i class="fas fa-pen"></i> {{ __('Edit recitation') }}</a>
    </section>

    {{-- Branches --}}
    <div class="rt-branches">
        @foreach(\App\Models\ContentItem::TYPES as $type)
            @php($items = $this->branches[$type])
            <section class="rt-branch rt-branch--{{ $type }}" wire:key="branch-{{ $type }}">
                <header class="rt-branch-head">
                    <i class="{{ \App\Models\ContentItem::TYPE_ICONS[$type] }}"></i>
                    <h3>{{ match ($type) { 'long_video' => __('Long video'), 'short' => __('Shorts'), default => __('Posts') } }}</h3>
                    <span class="cb-count">{{ $items->count() }}</span>
                </header>

                <div class="rt-nodes">
                    @foreach($items as $item)
                        @php($thumb = $item->thumbnailUrl())
                        <a href="{{ $item->boardUrl() }}" class="rt-node" wire:key="node-{{ $item->id }}">
                            <span class="rt-node-thumb rt-node-thumb--{{ $type }}">
                                @if($thumb)<img src="{{ $thumb }}" alt="" loading="lazy">@else<i class="{{ \App\Models\ContentItem::TYPE_ICONS[$type] }}"></i>@endif
                            </span>
                            <span class="rt-node-main">
                                <span class="cb-pill cb-pill--{{ $item->stage }}"><i class="{{ \App\Models\ContentItem::STAGE_ICONS[$item->stage] }}"></i> {{ $item->stageLabel() }}</span>
                                <span class="rt-node-chips">
                                    @foreach($this->channels->filter(fn ($channel) => $channel->accepts($type)) as $channel)
                                        <span class="cb-chip is-{{ $item->channelState($channel->key) }}" title="{{ $channel->name }}"><i class="{{ $channel->icon() }}"></i></span>
                                    @endforeach
                                </span>
                            </span>
                        </a>
                    @endforeach

                    @if($type === 'long_video' && $items->isEmpty())
                        <button type="button" class="rt-add" wire:click="startLongVideo" wire:loading.attr="disabled" wire:target="startLongVideo">
                            <i class="fas fa-plus"></i> {{ __('Make the long video') }}
                        </button>
                    @elseif($type === 'short')
                        <div class="rt-add-row">
                            <button type="button" class="rt-add" wire:click="autoShort" wire:loading.attr="disabled" wire:target="autoShort" @disabled(! $this->canAutoShort)>
                                <i class="fas fa-wand-magic-sparkles"></i> {{ __('Auto short') }}
                            </button>
                            <button type="button" class="rt-add" wire:click="editShort" wire:loading.attr="disabled" wire:target="editShort">
                                <i class="fas fa-scissors"></i> {{ __('Cut by hand') }}
                            </button>
                        </div>
                    @elseif($type === 'post')
                        <a href="{{ route('admin.make.posts', ['new' => $tilawa->id]) }}" class="rt-add">
                            <i class="fas fa-pen-nib"></i> {{ __('Write a post') }}
                        </a>
                    @endif
                </div>
            </section>
        @endforeach
    </div>
</div>
