@use('App\Livewire\Admin\VisitLog')
@use('App\Support\Country')
@use('App\Support\VisitSource')
@use('App\Support\VisitText')

@php($visits = $this->visits->take($shown))

<div class="vt" wire:poll.20s.visible>
    <div class="cb-bar">
        <nav class="cb-stages" aria-label="{{ __('Visits') }}">
            @foreach(VisitLog::FILTERS as $name)
                <button type="button" wire:key="vl-filter-{{ $name }}" wire:click="show('{{ $name }}')"
                        aria-pressed="{{ $filter === $name ? 'true' : 'false' }}"
                        class="cb-stage {{ $filter === $name ? 'is-active' : '' }}">
                    @if($name === 'live')<span class="vt-live-dot {{ $this->live->isEmpty() ? '' : 'is-on' }}" aria-hidden="true"></span>@endif
                    <span>{{ VisitLog::filterName($name) }}</span>
                    @if($name === 'live')<span class="cb-count">{{ $this->live->sum('visits') }}</span>@endif
                </button>
            @endforeach
        </nav>
        <div class="cb-tools">@include('livewire.admin.partials.visits-country-select')</div>
    </div>

    <div class="vt-body" wire:loading.class="is-loading" wire:target="show,country">
        @if($visits->isEmpty())
            <div class="cb-empty">
                <i class="fas fa-satellite-dish"></i>
                <p>{{ $filter === 'live' ? __('No one is on the site right now.') : __('No visits to show.') }}</p>
            </div>
        @else
            <ul class="vl-list">
                @foreach($visits as $visit)
                    @php($here = $visit->last_seen_at >= now()->subMinutes((int) config('visits.live_minutes')))
                    @php($open = $opened === $visit->id)
                    <li class="vl-visit {{ $open ? 'is-open' : '' }}" wire:key="vl-{{ $visit->id }}">
                        <button type="button" class="vl-row" wire:click="toggle({{ $visit->id }})" aria-expanded="{{ $open ? 'true' : 'false' }}">
                            <span class="vl-who">
                                @if($visit->country)<img src="{{ Country::flag($visit->country) }}" class="vt-flag" alt="" loading="lazy">@else<i class="fas fa-circle-question"></i>@endif
                                <span>
                                    <b>{{ Country::name($visit->country) }}</b>
                                    <small>{{ VisitText::deviceName($visit->device) }}@if($visit->browser) · {{ $visit->browser }}@endif</small>
                                </span>
                            </span>
                            <span class="vl-page">
                                <b><bdi>{{ $this->titles[$visit->lastPage?->path ?? $visit->landing_path] }}</bdi></b>
                                <small><i class="{{ VisitSource::icon($visit->source) }}"></i> <bdi>{{ VisitSource::label($visit->source) }}</bdi>@if($visit->is_returning) · {{ __('Came before') }}@endif</small>
                            </span>
                            <span class="vl-facts">
                                <span title="{{ __('Opened pages') }}"><i class="fas fa-file-lines"></i> {{ number_format($visit->pages) }}</span>
                                <span title="{{ __('Time listened') }}" @class(['is-off' => $visit->listen_seconds === 0])><i class="fas fa-headphones"></i> {{ VisitText::duration($visit->listen_seconds) }}</span>
                                @if($visit->troubles > 0)<span class="is-bad" title="{{ __('Problems') }}"><i class="fas fa-triangle-exclamation"></i> {{ number_format($visit->troubles) }}</span>@endif
                            </span>
                            <span class="vl-when">
                                @if($here)<span class="vt-live-dot is-on" aria-hidden="true"></span> <b>{{ __('Here now') }}</b>@else{{ $visit->last_seen_at->diffForHumans() }}@endif
                            </span>
                            <i class="fas fa-chevron-down vl-arrow" aria-hidden="true"></i>
                        </button>

                        @if($open)
                            <div class="vl-story">
                                <div class="vt-mirror-hd vl-story-hd"><h3>{{ __('Visitor') }}</h3><h3>{{ __('Site') }}</h3></div>
                                <ol class="vt-mirror">
                                    @foreach($this->journey as $step)
                                        <li class="vt-step" wire:key="vl-step-{{ $step['key'] }}">
                                            <div class="vt-side vt-side--visitor">
                                                @if($step['did'])
                                                    <p class="vt-side-text"><span class="vl-did">{{ $step['did'] }}</span>@if($step['detail'])<small>{{ $step['detail'] }}</small>@endif</p>
                                                @endif
                                            </div>
                                            <span class="vt-spine {{ $step['did'] ? '' : 'is-trouble' }}" aria-hidden="true"><i class="{{ $step['icon'] }}"></i></span>
                                            <div class="vt-side vt-side--site">
                                                @if($step['answer'])<span class="vt-speed is-{{ $step['rating'] ?? 'none' }}">{{ $step['answer'] }}</span>@endif
                                            </div>
                                        </li>
                                    @endforeach
                                </ol>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if($this->visits->count() > $shown)
                <div class="vl-more">
                    <button type="button" class="btn btn-ghost" wire:click="showMore" wire:loading.attr="disabled" wire:target="showMore">{{ __('Show more') }}</button>
                </div>
            @endif
        @endif
    </div>
</div>
