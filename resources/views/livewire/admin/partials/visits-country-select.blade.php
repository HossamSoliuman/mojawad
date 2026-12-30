<x-select wire:model.live="country" class="cb-select vt-country-select" aria-label="{{ __('Country') }}">
    <option value="">{{ __('All countries') }}</option>
    @foreach($this->countryChoices as $code => $name)
        <option value="{{ $code }}" wire:key="vt-choice-{{ $code }}" @selected($code === $country)>{{ $name }}</option>
    @endforeach
</x-select>
