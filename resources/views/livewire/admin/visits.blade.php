@use('App\Livewire\Admin\Visits')
@use('App\Services\VisitStats')
@use('App\Support\Country')
@use('App\Support\VisitSource')

<div class="vt">
    {{-- Sections, period and country --}}
    <div class="cb-bar">
        <nav class="cb-stages" role="tablist" aria-label="{{ __('Visits') }}">
            @foreach(Visits::SECTIONS as $key => $icon)
                <button type="button" role="tab" wire:key="vt-tab-{{ $key }}" wire:click="open('{{ $key }}')"
                        aria-selected="{{ $section === $key ? 'true' : 'false' }}"
                        class="cb-stage {{ $section === $key ? 'is-active' : '' }}">
                    <i class="{{ $icon }}"></i> <span>{{ Visits::sectionName($key) }}</span>
                </button>
            @endforeach
        </nav>

        <div class="cb-tools">
            <div class="range-pills" role="group" aria-label="{{ __('Period') }}">
                @foreach(Visits::PERIODS as $period)
                    <button type="button" wire:key="vt-days-{{ $period }}" wire:click="choosePeriod({{ $period }})"
                            aria-pressed="{{ $days === $period ? 'true' : 'false' }}"
                            class="range-pill {{ $days === $period ? 'active' : '' }}">{{ Visits::periodName($period) }}</button>
                @endforeach
            </div>
            <x-select wire:model.live="country" class="cb-select vt-country-select" aria-label="{{ __('Country') }}">
                <option value="">{{ __('All countries') }}</option>
                @foreach($this->countryChoices as $code => $name)
                    <option value="{{ $code }}" wire:key="vt-choice-{{ $code }}" @selected($code === $country)>{{ $name }}</option>
                @endforeach
            </x-select>
        </div>
    </div>

    @island(name: 'live')
        @use('App\Support\Country')
        <div class="vt-live" wire:poll.30s.visible>
            <span class="vt-live-dot {{ $this->live->isEmpty() ? '' : 'is-on' }}" aria-hidden="true"></span>
            <strong>{{ trans_choice('{0} No one is on the site right now|{1} One visitor is on the site now|[2,*] :count visitors are on the site now', $this->live->sum('visits')) }}</strong>
            @foreach($this->live->take(5) as $row)
                <span class="vt-live-place" wire:key="vt-live-{{ $row['code'] ?? 'none' }}">
                    @if($row['code'])<img src="{{ Country::flag($row['code']) }}" class="vt-flag" alt="">@endif
                    {{ Country::name($row['code']) }} <b>{{ $row['visits'] }}</b>
                </span>
            @endforeach
        </div>
    @endisland

    <div class="vt-body" wire:loading.class="is-loading" wire:target="open,choosePeriod,chooseCountry,country">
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
