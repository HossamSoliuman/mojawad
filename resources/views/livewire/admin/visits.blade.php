@use('App\Livewire\Admin\Visits')
@use('App\Support\Country')
@use('App\Support\VisitText')

<div class="vt">
    {{-- Who is here, period and country --}}
    <div class="cb-bar">
        @island(name: 'live')
            @use('App\Support\Country')
            <a href="{{ route('admin.visits.now') }}" class="vt-live" wire:poll.30s.visible>
                <span class="vt-live-dot {{ $this->live->isEmpty() ? '' : 'is-on' }}" aria-hidden="true"></span>
                <strong>{{ trans_choice('{0} No one is on the site right now|{1} One visitor is on the site now|[2,*] :count visitors are on the site now', $this->live->sum('visits')) }}</strong>
                @foreach($this->live->take(4) as $row)
                    <span class="vt-live-place" wire:key="vt-live-{{ $row['code'] ?? 'none' }}" title="{{ Country::name($row['code']) }}">
                        @if($row['code'])<img src="{{ Country::flag($row['code']) }}" class="vt-flag" alt="{{ Country::name($row['code']) }}">@else<i class="fas fa-circle-question"></i>@endif
                        <b>{{ $row['visits'] }}</b>
                    </span>
                @endforeach
            </a>
        @endisland

        <div class="cb-tools">
            <div class="range-pills" role="group" aria-label="{{ __('Period') }}">
                @foreach(Visits::PERIODS as $period)
                    <button type="button" wire:key="vt-days-{{ $period }}" wire:click="choosePeriod({{ $period }})"
                            aria-pressed="{{ $days === $period ? 'true' : 'false' }}"
                            class="range-pill {{ $days === $period ? 'active' : '' }}">{{ VisitText::periodName($period) }}</button>
                @endforeach
            </div>
            @include('livewire.admin.partials.visits-country-select')
        </div>
    </div>

    <div class="vt-body" wire:loading.class="is-loading" wire:target="choosePeriod,chooseCountry,country">
        @if($this->totals['visits'] === 0 && $section !== 'countries')
            <div class="cb-empty">
                <i class="fas fa-chart-line"></i>
                <p>{{ $country !== '' ? __('No visits from :country in this period.', ['country' => Country::name($country)]) : __('No visits in this period yet.') }}</p>
            </div>
        @else
            @include('livewire.admin.partials.visits-'.$section)
        @endif
    </div>
</div>
