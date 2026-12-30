@use('App\Support\VisitText')

<div class="kpi-grid">
    @foreach($this->headlines as $headline)
        <div class="kpi-card" wire:key="vt-kpi-{{ $loop->index }}">
            <div class="kpi-top">
                <div class="kpi-icon"><i class="{{ $headline['icon'] }}"></i></div>
                @include('livewire.admin.partials.visits-change', ['change' => $headline['change']])
            </div>
            <div class="kpi-val">{{ $headline['value'] }}</div>
            <div class="kpi-lbl">{{ $headline['label'] }}</div>
        </div>
    @endforeach
</div>

@include('livewire.admin.partials.visits-insights', ['rows' => $this->insights])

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
                        <strong>{{ $key === 'arrive' ? number_format($step['count']) : VisitText::percent($step['visitors']) }}</strong>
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
                        <strong>{{ VisitText::percent($step['site']) }}</strong>
                        <span>{{ $step['samples'] > 0 ? $step['answered'] : __('Nothing to measure yet') }}</span>
                        @if($step['typical'] !== null)
                            <small>{{ __('usually within :time', ['time' => VisitText::seconds($step['typical'])]) }}</small>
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

@include('livewire.admin.partials.visits-chart', ['title' => __('Visits over time'), 'icon' => 'fas fa-chart-line', 'chart' => $this->trend])
