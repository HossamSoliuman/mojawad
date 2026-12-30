@use('App\Support\VisitText')

@php($radio = $this->stats->radioSeconds())
@php($qaris = $this->stats->topQaris())
@php($searches = $this->stats->searches())
@php($week = $this->stats->week())
@php($pages = $this->stats->topPages())
@php($titles = $this->titles($pages))

<div class="vt-actions">
    @foreach($this->stats->actions() as $name => $times)
        <div class="vt-action" wire:key="vt-action-{{ $name }}">
            <i class="{{ VisitText::action($name)[0] }}"></i> <b>{{ number_format($times) }}</b> <span>{{ VisitText::action($name)[1] }}</span>
        </div>
    @endforeach
    <div class="vt-action"><i class="fas fa-tower-broadcast"></i> <b>{{ VisitText::duration($radio) }}</b> <span>{{ __('Live radio') }}</span></div>
</div>

<div class="vt-grid">
    <div class="vt-stack">
        <section class="panel">
            <div class="panel-hd"><i class="fas fa-headphones gold"></i> {{ __('Most heard recitations') }}</div>
            <div class="panel-bd">@include('livewire.admin.partials.visits-recitations', ['rows' => $this->stats->topRecitations()])</div>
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
    </div>

    <div class="vt-stack">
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
                            <span class="rank-val">{{ VisitText::duration($row['seconds']) }}</span>
                        </div>
                    @empty
                        <div class="att-clear">{{ __('No data yet.') }}</div>
                    @endforelse
                </div>
            </div>
        </section>

        <section class="panel">
            <div class="panel-hd"><i class="fas fa-file-lines gold"></i> {{ __('Most opened pages') }}</div>
            <table class="tbl">
                <thead><tr><th>{{ __('Page') }}</th><th>{{ __('Opened') }}</th><th>{{ __('Average stay') }}</th></tr></thead>
                <tbody>
                    @foreach($pages as $row)
                        <tr wire:key="vt-page-{{ $loop->index }}">
                            <td><a href="{{ url($row['path']) }}" target="_blank" rel="noopener" class="vt-page"><bdi>{{ $titles[$row['path']] }}</bdi></a></td>
                            <td>{{ number_format($row['views']) }}</td>
                            <td>{{ VisitText::duration($row['seconds']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    </div>

    <section class="panel vt-wide">
        <div class="panel-hd"><i class="fas fa-clock gold"></i> {{ __('When they come, by their own clock') }}</div>
        <div class="panel-bd">
            @php($peak = max(1, ...array_map(max(...), $week)))
            <div class="vt-week" role="table" aria-label="{{ __('When they come, by their own clock') }}">
                @foreach([6, 0, 1, 2, 3, 4, 5] as $weekday)
                    <div class="vt-week-row" role="row" wire:key="vt-week-{{ $weekday }}">
                        <span class="vt-week-day" role="rowheader">{{ VisitText::weekday($weekday) }}</span>
                        @foreach($week[$weekday] as $hour => $visits)
                            <span class="vt-week-cell" role="cell" style="--heat:{{ $visits > 0 ? round(12 + $visits / $peak * 88) : 0 }}%"
                                  aria-label="{{ sprintf('%02d:00', $hour) }}: {{ $visits }}">
                                <span class="vt-tip"><b>{{ trans_choice('{0} No visits|{1} One visit|[2,*] :count visits', $visits, ['count' => number_format($visits)]) }}</b> <bdi>{{ sprintf('%02d:00', $hour) }}</bdi></span>
                            </span>
                        @endforeach
                    </div>
                @endforeach
                <div class="vt-week-row vt-week-hours" aria-hidden="true">
                    <span></span>
                    @foreach(range(0, 23) as $hour)<small>{{ $hour % 3 === 0 ? sprintf('%02d', $hour) : '' }}</small>@endforeach
                </div>
            </div>
        </div>
    </section>
</div>
