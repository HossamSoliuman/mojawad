@use('App\Services\VisitInsights')
@use('App\Services\VisitStats')
@use('App\Support\Country')
@use('App\Support\VisitText')

@if($country !== '')
    <div class="vt-here">
        <h2><img src="{{ Country::flag($country) }}" class="vt-flag vt-flag--lg" alt=""> {{ Country::name($country) }}</h2>
        <button type="button" class="btn btn-ghost btn-sm" wire:click="chooseCountry('{{ $country }}')">
            <i class="fas fa-xmark"></i> {{ __('All countries') }}
        </button>
    </div>
    @if($this->comparison === [])
        <div class="cb-empty"><i class="fas fa-earth-africa"></i><p>{{ __('No visits from :country in this period.', ['country' => Country::name($country)]) }}</p></div>
    @else
        @include('livewire.admin.partials.visits-insights', ['rows' => $this->insights])
        <section class="panel vt-panel vt-country">
            <table class="tbl vt-compare">
                <thead><tr><th></th><th>{{ Country::name($country) }}</th><th>{{ __('All countries') }}</th></tr></thead>
                <tbody>
                    @foreach($this->comparison as $row)
                        <tr wire:key="vt-compare-{{ $loop->index }}"><td>{{ $row['label'] }}</td><td><strong>{{ $row['here'] }}</strong></td><td>{{ $row['world'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
            <div class="vt-country-top">
                <h3>{{ __('Most heard recitations') }}</h3>
                @include('livewire.admin.partials.visits-recitations', ['rows' => $this->stats->topRecitations(6)])
            </div>
        </section>
        @include('livewire.admin.partials.visits-chart', ['title' => __('Visits over time'), 'icon' => 'fas fa-chart-line', 'chart' => $this->trend])
    @endif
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
                    <th>{{ __('Over time') }}</th>
                    <th>{{ __('Pressed play') }}</th>
                    <th>{{ __('Listening per listener') }}</th>
                    <th>{{ __('Came back') }}</th>
                    <th>{{ __('Page opens in') }}</th>
                    <th>{{ __('Sound starts in') }}</th>
                    <th>{{ __('Stands out') }}</th>
                </tr>
            </thead>
            <tbody>
                @php($most = max(1, $this->countries->max('visits')))
                @php($trends = $this->stats->countryTrends())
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
                                <small>{{ VisitText::percent($row['share']) }}</small>
                            </div>
                        </td>
                        <td>
                            <div class="vt-trend">
                                @if(count($trends[$row['code'] ?? ''] ?? []) > 1)
                                    <svg viewBox="0 0 100 24" preserveAspectRatio="none" class="vt-spark" aria-hidden="true"><polyline points="{{ VisitText::sparkline($trends[$row['code'] ?? '']) }}" /></svg>
                                @endif
                                @include('livewire.admin.partials.visits-change', ['change' => $row['change']])
                            </div>
                        </td>
                        <td>{{ VisitText::percent($row['played']) }}</td>
                        <td>{{ VisitText::duration($row['average_listen']) }}</td>
                        <td>{{ VisitText::percent($row['returning']) }}</td>
                        <td><span class="vt-speed is-{{ VisitStats::rate('lcp_ms', $row['page_ms']) ?? 'none' }}">{{ VisitText::seconds($row['page_ms']) }}</span></td>
                        <td><span class="vt-speed is-{{ VisitStats::rate('sound_ms', $row['sound_ms']) ?? 'none' }}">{{ VisitText::seconds($row['sound_ms']) }}</span></td>
                        <td>
                            <div class="vt-marks">
                                @foreach(VisitInsights::marks($row, $this->stats) as $mark)
                                    <span class="vt-mark is-{{ $mark['tone'] }}" wire:key="vt-mark-{{ $row['code'] ?? 'none' }}-{{ $loop->index }}">{{ $mark['text'] }}</span>
                                @endforeach
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
