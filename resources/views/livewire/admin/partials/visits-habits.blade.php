@use('App\Livewire\Admin\Visits')
@use('App\Support\VisitSource')

@php($radio = $this->stats->radioSeconds())
@php($qaris = $this->stats->topQaris())
@php($sources = $this->stats->sources())
@php($searches = $this->stats->searches())
@php($hours = $this->stats->hours())
@php($devices = $this->stats->split('device'))
@php($browsers = $this->stats->split('browser')->take(6))
@php($pages = $this->stats->topPages())
@php($titles = $this->titles($pages))

<div class="vt-actions">
    @foreach($this->stats->actions() as $name => $times)
        <div class="vt-action" wire:key="vt-action-{{ $name }}">
            <i class="{{ Visits::action($name)[0] }}"></i> <b>{{ number_format($times) }}</b> <span>{{ Visits::action($name)[1] }}</span>
        </div>
    @endforeach
    <div class="vt-action"><i class="fas fa-tower-broadcast"></i> <b>{{ Visits::duration($radio) }}</b> <span>{{ __('Live radio') }}</span></div>
</div>

<div class="vt-grid">
    <section class="panel">
        <div class="panel-hd"><i class="fas fa-headphones gold"></i> {{ __('Most heard recitations') }}</div>
        <div class="panel-bd">@include('livewire.admin.partials.visits-recitations', ['rows' => $this->stats->topRecitations()])</div>
    </section>

    <section class="panel">
        <div class="panel-hd"><i class="fas fa-microphone-lines gold"></i> {{ __('Most heard reciters') }}</div>
        <div class="panel-bd">
            @php($longest = max(1, $qaris->max('seconds')))
            <div class="rank-list">
                @forelse($qaris as $row)
                    <div class="rank-item" wire:key="vt-qari-{{ $row['qari']->id }}">
                        <span class="rank-pos">{{ $loop->iteration }}</span>
                        <img src="{{ $row['qari']->image_url }}" class="rank-img round" alt="" loading="lazy">
                        <div class="rank-info">
                            <div class="rank-title">{{ $row['qari']->name }}</div>
                            <div class="rank-bar"><span style="width:{{ $row['seconds'] / $longest * 100 }}%"></span></div>
                        </div>
                        <span class="rank-val">{{ Visits::duration($row['seconds']) }}</span>
                    </div>
                @empty
                    <div class="att-clear">{{ __('No data yet.') }}</div>
                @endforelse
            </div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-hd"><i class="fas fa-signs-post gold"></i> {{ __('Where they come from') }}</div>
        <table class="tbl">
            <thead><tr><th>{{ __('Source') }}</th><th>{{ __('Visits') }}</th><th>{{ __('Pressed play') }}</th></tr></thead>
            <tbody>
                @php($most = max(1, $sources->max('visits')))
                @foreach($sources as $row)
                    <tr wire:key="vt-source-{{ $loop->index }}">
                        <td><span class="vt-place"><i class="{{ VisitSource::icon($row['source']) }}"></i> <bdi>{{ VisitSource::label($row['source']) }}</bdi></span></td>
                        <td><div class="vt-count"><b>{{ number_format($row['visits']) }}</b><span class="vt-bar vt-bar--people"><span style="width:{{ $row['visits'] / $most * 100 }}%"></span></span></div></td>
                        <td>{{ Visits::percent($row['played']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <section class="panel">
        <div class="panel-hd"><i class="fas fa-magnifying-glass gold"></i> {{ __('What they search for') }}</div>
        <div class="panel-bd">
            <ul class="vt-searches">
                @forelse($searches as $row)
                    <li wire:key="vt-search-{{ $loop->index }}" @class(['is-missing' => ! $row['found']])>
                        <bdi>{{ $row['words'] }}</bdi>
                        @unless($row['found'])<em><i class="fas fa-circle-exclamation"></i> {{ __('Nothing found') }}</em>@endunless
                        <b>{{ number_format($row['times']) }}</b>
                    </li>
                @empty
                    <li class="att-clear">{{ __('No searches in this period.') }}</li>
                @endforelse
            </ul>
        </div>
    </section>

    <section class="panel">
        <div class="panel-hd"><i class="fas fa-clock gold"></i> {{ __('When they come, by their own clock') }}</div>
        <div class="panel-bd">
            @php($peak = max(1, max($hours)))
            <div class="vt-hours">
                @foreach($hours as $hour => $visits)
                    <div class="vt-hour {{ $visits === $peak ? 'is-peak' : '' }}" tabindex="0" wire:key="vt-hour-{{ $hour }}"
                         aria-label="{{ sprintf('%02d:00', $hour) }}: {{ $visits }}">
                        <span class="vt-tip"><b>{{ number_format($visits) }}</b> <bdi>{{ sprintf('%02d:00', $hour) }}</bdi></span>
                        <span class="vt-hour-track"><span class="vt-hour-bar" style="height:{{ $visits / $peak * 100 }}%"></span></span>
                        <small>{{ $hour % 6 === 0 ? sprintf('%02d', $hour) : '' }}</small>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-hd"><i class="fas fa-mobile-screen gold"></i> {{ __('What they browse with') }}</div>
        <div class="panel-bd">
            @foreach([$devices->mapWithKeys(fn ($visits, $device) => [Visits::deviceName($device) => $visits]), $browsers->mapWithKeys(fn ($visits, $browser) => [$browser ?: __('Unknown') => $visits])] as $group)
                <ul class="vt-shares" wire:key="vt-shares-{{ $loop->index }}">
                    @foreach($group as $name => $visits)
                        @php($share = $visits / $this->totals['visits'] * 100)
                        <li wire:key="vt-share-{{ $loop->parent->index }}-{{ $loop->index }}">
                            <span>{{ $name }}</span>
                            <span class="vt-bar vt-bar--people"><span style="width:{{ $share }}%"></span></span>
                            <b>{{ round($share) }}%</b>
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </div>
    </section>

    <section class="panel vt-wide">
        <div class="panel-hd"><i class="fas fa-file-lines gold"></i> {{ __('Most opened pages') }}</div>
        <table class="tbl">
            <thead><tr><th>{{ __('Page') }}</th><th>{{ __('Opened') }}</th><th>{{ __('Average stay') }}</th></tr></thead>
            <tbody>
                @foreach($pages as $row)
                    <tr wire:key="vt-page-{{ $loop->index }}">
                        <td><a href="{{ url($row['path']) }}" target="_blank" rel="noopener" class="vt-page"><bdi>{{ $titles[$row['path']] }}</bdi></a></td>
                        <td>{{ number_format($row['views']) }}</td>
                        <td>{{ Visits::duration($row['seconds']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
</div>
