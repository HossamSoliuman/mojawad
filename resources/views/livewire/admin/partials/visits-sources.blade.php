@use('App\Support\VisitSource')
@use('App\Support\VisitText')

@php($sources = $this->stats->sources())
@php($campaigns = $this->stats->campaigns())
@php($landings = $this->stats->landings())
@php($devices = $this->stats->split('device'))
@php($browsers = $this->stats->split('browser')->take(6))
@php($systems = $this->stats->split('os')->take(6))
@php($titles = $this->titles($landings))

<div class="tbl-wrap vt-table vt-panel">
    <table class="tbl">
        <thead>
            <tr>
                <th>{{ __('Source') }}</th>
                <th>{{ __('Visits') }}</th>
                <th>{{ __('Change') }}</th>
                <th>{{ __('Pressed play') }}</th>
                <th>{{ __('Listening per listener') }}</th>
                <th>{{ __('Came back') }}</th>
                <th>{{ __('Left right away') }}</th>
            </tr>
        </thead>
        <tbody>
            @php($most = max(1, $sources->max('visits')))
            @foreach($sources as $row)
                <tr wire:key="vt-source-{{ $loop->index }}">
                    <td><span class="vt-place"><i class="{{ VisitSource::icon($row['source']) }}"></i> <bdi>{{ VisitSource::label($row['source']) }}</bdi></span></td>
                    <td>
                        <div class="vt-count">
                            <b>{{ number_format($row['visits']) }}</b>
                            <span class="vt-bar vt-bar--people"><span style="width:{{ $row['visits'] / $most * 100 }}%"></span></span>
                            <small>{{ round($row['visits'] / $this->totals['visits'] * 100) }}%</small>
                        </div>
                    </td>
                    <td>@if($row['change'] !== null)@include('livewire.admin.partials.visits-change', ['change' => $row['change']])@else — @endif</td>
                    <td>{{ VisitText::percent($row['played']) }}</td>
                    <td>{{ VisitText::duration($row['average_listen']) }}</td>
                    <td>{{ VisitText::percent($row['returning']) }}</td>
                    <td>{{ VisitText::percent($row['left']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<div class="vt-grid">
    <section class="panel">
        <div class="panel-hd"><i class="fas fa-door-open gold"></i> {{ __('The first page they see') }}</div>
        <table class="tbl">
            <thead><tr><th>{{ __('Page') }}</th><th>{{ __('Visits') }}</th><th>{{ __('Pressed play') }}</th><th>{{ __('Left right away') }}</th></tr></thead>
            <tbody>
                @foreach($landings as $row)
                    <tr wire:key="vt-landing-{{ $loop->index }}">
                        <td><a href="{{ url($row['path']) }}" target="_blank" rel="noopener" class="vt-page"><bdi>{{ $titles[$row['path']] }}</bdi></a></td>
                        <td>{{ number_format($row['visits']) }}</td>
                        <td>{{ VisitText::percent($row['played']) }}</td>
                        <td>{{ VisitText::percent($row['left']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <div class="vt-stack">
        <section class="panel">
            <div class="panel-hd"><i class="fas fa-bullhorn gold"></i> {{ __('Brought by your posts') }}</div>
            @if($campaigns->isEmpty())
                <div class="panel-bd att-clear">{{ __('No visits from posts in this period.') }}</div>
            @else
                <table class="tbl">
                    <thead><tr><th>{{ __('Posts') }}</th><th>{{ __('Visits') }}</th><th>{{ __('Pressed play') }}</th><th>{{ __('Listening per listener') }}</th></tr></thead>
                    <tbody>
                        @foreach($campaigns as $row)
                            <tr wire:key="vt-campaign-{{ $loop->index }}">
                                <td><span class="vt-place"><i class="{{ VisitSource::icon($row['source']) }}" title="{{ VisitSource::label($row['source']) }}"></i> <bdi>{{ VisitText::campaignName($row['campaign']) }}</bdi></span></td>
                                <td>{{ number_format($row['visits']) }}</td>
                                <td>{{ VisitText::percent($row['played']) }}</td>
                                <td>{{ VisitText::duration($row['average_listen']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <section class="panel">
            <div class="panel-hd"><i class="fas fa-mobile-screen gold"></i> {{ __('What they browse with') }}</div>
            <div class="panel-bd">
                @foreach([$devices->mapWithKeys(fn ($visits, $device) => [VisitText::deviceName($device) => $visits]), $systems->mapWithKeys(fn ($visits, $system) => [$system ?: __('Unknown') => $visits]), $browsers->mapWithKeys(fn ($visits, $browser) => [$browser ?: __('Unknown') => $visits])] as $group)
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
    </div>
</div>
