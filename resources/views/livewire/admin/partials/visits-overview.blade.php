@use('App\Livewire\Admin\Visits')

<div class="kpi-grid">
    @foreach($this->headlines as $headline)
        <div class="kpi-card" wire:key="vt-kpi-{{ $loop->index }}">
            <div class="kpi-top">
                <div class="kpi-icon"><i class="{{ $headline['icon'] }}"></i></div>
                @if($headline['change'] !== null)
                    @php($direction = $headline['change'] <=> 0)
                    <span class="kpi-delta {{ ['down', 'flat', 'up'][$direction + 1] }}" title="{{ __('Compared with the period before') }}">
                        <i class="fas {{ ['fa-arrow-down', 'fa-minus', 'fa-arrow-up'][$direction + 1] }}"></i> <bdi>{{ abs($headline['change']) }}%</bdi>
                    </span>
                @endif
            </div>
            <div class="kpi-val">{{ $headline['value'] }}</div>
            <div class="kpi-lbl">{{ $headline['label'] }}</div>
        </div>
    @endforeach
</div>

<section class="panel vt-panel">
    <div class="panel-hd vt-mirror-hd">
        <h2>{{ __('Visitor') }}</h2>
        <h2>{{ __('Site') }}</h2>
    </div>
    <ol class="vt-mirror">
        @foreach($this->mirror as $key => $step)
            <li class="vt-step {{ $step['weakest'] ? 'is-weakest' : '' }}" wire:key="vt-step-{{ $key }}">
                <div class="vt-side vt-side--visitor">
                    <p class="vt-side-text">
                        <strong>{{ $key === 'arrive' ? number_format($step['count']) : Visits::percent($step['visitors']) }}</strong>
                        <span>{{ $step['did'] }}</span>
                        @if($key !== 'arrive')
                            <small>{{ trans_choice('{0} No visits|{1} One visit|[2,*] :count visits', $step['count'], ['count' => number_format($step['count'])]) }}</small>
                        @endif
                    </p>
                    <div class="vt-bar">
                        <span style="width:{{ $step['visitors'] ?? 0 }}%"></span>
                        @if($key !== 'arrive' && isset($step['world']['visitors']))
                            <i style="--at:{{ $step['world']['visitors'] }}%" title="{{ __('All countries') }}: {{ $step['world']['visitors'] }}%"></i>
                        @endif
                    </div>
                </div>

                <span class="vt-spine" aria-hidden="true"><i class="{{ $step['icon'] }}"></i></span>

                <div class="vt-side vt-side--site">
                    <p class="vt-side-text">
                        <strong>{{ Visits::percent($step['site']) }}</strong>
                        <span>{{ $step['samples'] > 0 ? $step['answered'] : __('Nothing to measure yet') }}</span>
                        @if($step['typical'] !== null)
                            <small>{{ __('usually within :time', ['time' => Visits::seconds($step['typical'])]) }}</small>
                        @endif
                        @if($step['weakest'])
                            <em class="vt-weak"><i class="fas fa-triangle-exclamation"></i> {{ __('Weakest point') }}</em>
                        @endif
                    </p>
                    <div class="vt-bar">
                        <span style="width:{{ $step['site'] ?? 0 }}%"></span>
                        @if(isset($step['world']['site']))
                            <i style="--at:{{ $step['world']['site'] }}%" title="{{ __('All countries') }}: {{ $step['world']['site'] }}%"></i>
                        @endif
                    </div>
                </div>
            </li>
        @endforeach
    </ol>
    @if($country !== '')
        <p class="vt-key"><i class="vt-key-mark" aria-hidden="true"></i> {{ __('All countries') }}</p>
    @endif
</section>

<section class="panel vt-panel">
    <div class="panel-hd vt-chart-hd">
        <h2><i class="fas fa-chart-line gold"></i> {{ __('Visits over time') }}</h2>
        <ul class="vt-legend">
            @foreach($this->trend['series'] as $series)
                <li wire:key="vt-legend-{{ $loop->index }}"><i style="background:{{ $series['color'] }}"></i> {{ $series['label'] }}</li>
            @endforeach
        </ul>
    </div>
    <div class="panel-bd">
        <div class="vt-chart" wire:key="vt-trend-{{ md5(json_encode($this->trend)) }}" wire:ignore>
            <canvas data-chart="visits" data-values='@json($this->trend)' x-data x-init="window.drawChart?.($el)" role="img" aria-label="{{ __('Visits over time') }}"></canvas>
        </div>
        <table class="vt-sr">
            <caption>{{ __('Visits over time') }}</caption>
            <tr><th></th>@foreach($this->trend['series'] as $series)<th>{{ $series['label'] }}</th>@endforeach</tr>
            @foreach($this->trend['labels'] as $i => $label)
                <tr><th>{{ $label }}</th>@foreach($this->trend['series'] as $series)<td>{{ $series['values'][$i] }}</td>@endforeach</tr>
            @endforeach
        </table>
    </div>
</section>
