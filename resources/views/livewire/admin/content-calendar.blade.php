<div class="cal">
    @php($start = $this->start())
    @php($today = now($tz)->format('Y-m-d'))

    <div class="cb-bar">
        <div class="cal-nav">
            <button type="button" class="btn-icon" wire:click="previous" aria-label="{{ __('Previous month') }}"><i class="fas fa-chevron-left flip-rtl"></i></button>
            <h2 class="cal-month">{{ $start->locale(app()->getLocale())->translatedFormat('F Y') }}</h2>
            <button type="button" class="btn-icon" wire:click="next" aria-label="{{ __('Next month') }}"><i class="fas fa-chevron-right flip-rtl"></i></button>
            <button type="button" class="btn btn-ghost btn-sm" wire:click="today">{{ __('Today') }}</button>
        </div>
        <x-select wire:model.live="channel" class="cb-select" aria-label="{{ __('Channel') }}">
            <option value="">{{ __('All channels') }}</option>
            @foreach($this->channels as $option)
                <option value="{{ $option->key }}" wire:key="cal-ch-{{ $option->key }}">{{ $option->name }}</option>
            @endforeach
        </x-select>
    </div>

    <div class="cal-grid" role="grid" wire:loading.class="is-loading">
        @foreach($this->weeks[0] as $day)
            <div class="cal-dow" role="columnheader">{{ $day->locale(app()->getLocale())->translatedFormat('l') }}</div>
        @endforeach

        @foreach($this->weeks as $week)
            @foreach($week as $day)
                @php($key = $day->format('Y-m-d'))
                @php($entries = $this->byDay->get($key, collect()))
                <div role="gridcell" wire:key="day-{{ $key }}"
                     class="cal-day {{ $day->month !== $start->month ? 'is-out' : '' }} {{ $key === $today ? 'is-today' : '' }}">
                    <span class="cal-date">{{ $day->day }}</span>
                    @foreach($entries->take(4) as $delivery)
                        @php($item = $delivery->contentItem)
                        @php($state = $delivery->status === 'failed' ? 'failed' : ($delivery->isLive() ? 'live' : 'scheduled'))
                        <a href="{{ $item->boardUrl() }}" class="cal-entry is-{{ $state }}" wire:key="entry-{{ $delivery->id }}"
                           title="{{ $item->title }} · {{ $delivery->goesOutAt()->timezone($tz)->format('H:i') }}">
                            <i class="{{ \App\Models\Channel::ICONS[$delivery->channel] ?? 'fa-solid fa-share-nodes' }}"></i>
                            <span class="cal-time">{{ $delivery->goesOutAt()->timezone($tz)->format('H:i') }}</span>
                            <span class="cal-title">{{ $item->title ?: $item->typeLabel() }}</span>
                        </a>
                    @endforeach
                    @if($entries->count() > 4)
                        <span class="cal-more">+{{ $entries->count() - 4 }}</span>
                    @endif
                </div>
            @endforeach
        @endforeach
    </div>
</div>
