@use('App\Livewire\Admin\Visits')
@use('App\Services\VisitStats')
@use('App\Support\Country')
@use('App\Support\VisitSource')

@if($country !== '' && $this->comparison !== [])
    @php($source = $this->stats->sources(1)->first())
    @php($device = $this->stats->split('device')->keys()->first())
    <section class="panel vt-panel">
        <div class="panel-hd vt-chart-hd">
            <h2><img src="{{ Country::flag($country) }}" class="vt-flag vt-flag--lg" alt=""> {{ Country::name($country) }}</h2>
            <button type="button" class="btn btn-ghost btn-sm" wire:click="chooseCountry('{{ $country }}')">
                <i class="fas fa-xmark"></i> {{ __('All countries') }}
            </button>
        </div>
        <div class="vt-country">
            <table class="tbl vt-compare">
                <thead><tr><th></th><th>{{ Country::name($country) }}</th><th>{{ __('All countries') }}</th></tr></thead>
                <tbody>
                    @foreach($this->comparison as $row)
                        <tr wire:key="vt-compare-{{ $loop->index }}"><td>{{ $row['label'] }}</td><td><strong>{{ $row['here'] }}</strong></td><td>{{ $row['world'] }}</td></tr>
                    @endforeach
                    <tr><td>{{ __('Busiest hour, their time') }}</td><td colspan="2"><strong><bdi>{{ $this->busiestHour ?? '—' }}</bdi></strong></td></tr>
                    <tr><td>{{ __('Mostly come from') }}</td><td colspan="2"><strong>{{ $source ? VisitSource::label($source['source']) : '—' }}</strong></td></tr>
                    <tr><td>{{ __('Mostly on') }}</td><td colspan="2"><strong>{{ $device !== null ? Visits::deviceName($device) : '—' }}</strong></td></tr>
                </tbody>
            </table>
            <div class="vt-country-top">
                <h3>{{ __('Most heard recitations') }}</h3>
                @include('livewire.admin.partials.visits-recitations', ['rows' => $this->stats->topRecitations(5)])
            </div>
        </div>
    </section>
@endif

@if($this->countries->isEmpty())
    <div class="cb-empty"><i class="fas fa-earth-africa"></i><p>{{ __('No visits in this period yet.') }}</p></div>
@else
    <div class="tbl-wrap vt-table">
        <table class="tbl">
            <thead>
                <tr>
                    <th>{{ __('Country') }}</th>
                    <th>{{ __('Visits') }}</th>
                    <th>{{ __('Pressed play') }}</th>
                    <th>{{ __('Listening per listener') }}</th>
                    <th>{{ __('Came back') }}</th>
                    <th>{{ __('Page opens in') }}</th>
                    <th>{{ __('Sound starts in') }}</th>
                    <th>{{ __('Most heard reciter') }}</th>
                </tr>
            </thead>
            <tbody>
                @php($most = max(1, $this->countries->max('visits')))
                @foreach($this->countries as $row)
                    <tr wire:key="vt-country-{{ $row['code'] ?? 'none' }}" @class(['is-chosen' => $row['code'] !== null && $row['code'] === $country])>
                        <td>
                            @if($row['code'])
                                <button type="button" class="vt-place" wire:click="chooseCountry('{{ $row['code'] }}')" aria-pressed="{{ $row['code'] === $country ? 'true' : 'false' }}">
                                    <img src="{{ Country::flag($row['code']) }}" class="vt-flag" alt="" loading="lazy"> {{ Country::name($row['code']) }}
                                </button>
                            @else
                                <span class="vt-place"><i class="fas fa-circle-question"></i> {{ Country::name(null) }}</span>
                            @endif
                        </td>
                        <td>
                            <div class="vt-count">
                                <b>{{ number_format($row['visits']) }}</b>
                                <span class="vt-bar vt-bar--people"><span style="width:{{ $row['visits'] / $most * 100 }}%"></span></span>
                                <small>{{ Visits::percent($row['share']) }}</small>
                            </div>
                        </td>
                        <td>{{ Visits::percent($row['played']) }}</td>
                        <td>{{ Visits::duration($row['average_listen']) }}</td>
                        <td>{{ Visits::percent($row['returning']) }}</td>
                        <td><span class="vt-speed is-{{ VisitStats::rate('lcp_ms', $row['page_ms']) ?? 'none' }}">{{ Visits::seconds($row['page_ms']) }}</span></td>
                        <td><span class="vt-speed is-{{ VisitStats::rate('sound_ms', $row['sound_ms']) ?? 'none' }}">{{ Visits::seconds($row['sound_ms']) }}</span></td>
                        <td>{{ $row['qari']?->name ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
