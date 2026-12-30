@use('App\Services\VisitStats')
@use('App\Support\Country')
@use('App\Support\VisitText')

@php($slow = $this->stats->slowPages())
@php($problems = $this->stats->problems())
@php($titles = $this->titles($slow->concat($problems)))

<div class="vt-measures">
    @foreach($this->stats->speed() as $measure => $row)
        @php([$icon, $rating] = VisitText::ratingName($row['rating']))
        <div class="vt-measure is-{{ $row['rating'] ?? 'none' }}" wire:key="vt-measure-{{ $measure }}">
            <h2>{{ VisitText::measureName($measure) }}</h2>
            <p class="vt-measure-val">
                <strong>{{ VisitText::measured($measure, $row['typical']) }}</strong>
                <span class="vt-rating"><i class="{{ $icon }}"></i> {{ $rating }}</span>
            </p>
            @if($row['samples'] > 0)
                <div class="vt-split" role="img" aria-label="{{ __('Good') }} {{ $row['good'] }}%, {{ __('Fair') }} {{ $row['middling'] }}%, {{ __('Poor') }} {{ $row['poor'] }}%">
                    @foreach(['good', 'middling', 'poor'] as $part)
                        @if($row[$part] > 0)
                            <span class="is-{{ $part }}" style="flex-grow:{{ $row[$part] }}" title="{{ VisitText::ratingName($part)[1] }}: {{ $row[$part] }}%"></span>
                        @endif
                    @endforeach
                </div>
                <small>{{ __(':share% good', ['share' => $row['good']]) }} · {{ trans_choice('{1} One measurement|[2,*] :count measurements', $row['samples'], ['count' => number_format($row['samples'])]) }}</small>
            @endif
        </div>
    @endforeach
</div>

@if($days > 1)
    @include('livewire.admin.partials.visits-chart', ['title' => __('Speed over time'), 'icon' => 'fas fa-gauge-high', 'chart' => $this->speedTrend])
@endif

<div class="vt-grid">
    <section class="panel">
        <div class="panel-hd"><i class="fas fa-hourglass-half gold"></i> {{ __('Slowest pages') }}</div>
        <table class="tbl">
            <thead><tr><th>{{ __('Page') }}</th><th>{{ __('Page opens in') }}</th><th>{{ __('Opened') }}</th></tr></thead>
            <tbody>
                @forelse($slow as $row)
                    <tr wire:key="vt-slow-{{ $loop->index }}">
                        <td><a href="{{ url($row['path']) }}" target="_blank" rel="noopener" class="vt-page"><bdi>{{ $titles[$row['path']] }}</bdi></a></td>
                        <td><span class="vt-speed is-{{ VisitStats::rate('lcp_ms', $row['ms']) }}">{{ VisitText::seconds($row['ms']) }}</span></td>
                        <td>{{ number_format($row['samples']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="att-clear">{{ __('No data yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <div class="vt-stack">
        <section class="panel">
            <div class="panel-hd"><i class="fas fa-earth-africa gold"></i> {{ __('Speed by country') }}</div>
            <table class="tbl">
                <thead><tr><th>{{ __('Country') }}</th><th>{{ __('Page opens in') }}</th><th>{{ __('Sound starts in') }}</th></tr></thead>
                <tbody>
                    @forelse($this->countries->filter(fn (array $row): bool => $row['page_ms'] !== null || $row['sound_ms'] !== null)->sortByDesc('page_ms')->take(8) as $row)
                        <tr wire:key="vt-speed-{{ $row['code'] ?? 'none' }}" @class(['is-chosen' => $row['code'] !== null && $row['code'] === $country])>
                            <td><span class="vt-place">@if($row['code'])<img src="{{ Country::flag($row['code']) }}" class="vt-flag" alt="" loading="lazy">@else<i class="fas fa-circle-question"></i>@endif {{ Country::name($row['code']) }}</span></td>
                            <td><span class="vt-speed is-{{ VisitStats::rate('lcp_ms', $row['page_ms']) ?? 'none' }}">{{ VisitText::seconds($row['page_ms']) }}</span></td>
                            <td><span class="vt-speed is-{{ VisitStats::rate('sound_ms', $row['sound_ms']) ?? 'none' }}">{{ VisitText::seconds($row['sound_ms']) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="att-clear">{{ __('No data yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section class="panel">
            <div class="panel-hd"><i class="fas fa-mobile-screen gold"></i> {{ __('Speed by device') }}</div>
            <table class="tbl">
                <thead><tr><th>{{ __('Device') }}</th><th>{{ __('Page opens in') }}</th><th>{{ __('Opened') }}</th></tr></thead>
                <tbody>
                    @forelse($this->stats->deviceSpeeds() as $device => $row)
                        <tr wire:key="vt-device-{{ $device }}">
                            <td>{{ VisitText::deviceName($device) }}</td>
                            <td><span class="vt-speed is-{{ VisitStats::rate('lcp_ms', $row['ms']) }}">{{ VisitText::seconds($row['ms']) }}</span></td>
                            <td>{{ number_format($row['samples']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="att-clear">{{ __('No data yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>

    <section class="panel vt-wide">
        <div class="panel-hd"><i class="fas fa-triangle-exclamation gold"></i> {{ __('What went wrong') }}</div>
        @if($problems->isEmpty())
            <div class="panel-bd att-clear"><i class="fas fa-circle-check"></i> {{ __('Nothing went wrong in this period.') }}</div>
        @else
            <table class="tbl">
                <thead><tr><th>{{ __('Problem') }}</th><th>{{ __('Where') }}</th><th>{{ __('Visits') }}</th><th>{{ __('Times') }}</th><th>{{ __('Last time') }}</th></tr></thead>
                <tbody>
                    @foreach($problems as $row)
                        <tr wire:key="vt-problem-{{ $loop->index }}">
                            <td>
                                {{ VisitText::problemName($row) }}
                                @if($row['name'] === 'page_error')<code class="vt-code" dir="ltr">{{ $row['label'] }}</code>@endif
                            </td>
                            <td>
                                @if($row['tilawa'])
                                    <a href="{{ route('admin.recitations.show', $row['tilawa']) }}" class="vt-page">{{ $row['tilawa']->title }}</a>
                                @elseif($row['name'] !== 'page_error' || $row['path'] === null)
                                    {{ __('Live radio') }}
                                @else
                                    <a href="{{ url($row['path']) }}" target="_blank" rel="noopener" class="vt-page"><bdi>{{ $titles[$row['path']] }}</bdi></a>
                                @endif
                            </td>
                            <td>{{ number_format($row['visits']) }}</td>
                            <td>{{ number_format($row['times']) }}</td>
                            <td>{{ $row['last']->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>
