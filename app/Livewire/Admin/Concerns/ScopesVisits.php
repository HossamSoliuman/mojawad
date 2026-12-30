<?php

namespace App\Livewire\Admin\Concerns;

use App\Services\VisitStats;
use App\Support\Country;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * The country the visits pages are narrowed to. It is kept in the session, so
 * it stays chosen while moving between them.
 */
trait ScopesVisits
{
    #[Url(except: '')]
    public string $country = '';

    public function bootScopesVisits(): void
    {
        abort_unless((bool) auth()->user()?->hasRole('admin'), 403);
    }

    public function mountScopesVisits(): void
    {
        if (! request()->query->has('country')) {
            $this->country = (string) session('admin.visits.country', '');
        }

        $this->updatedCountry();
    }

    public function updatedCountry(): void
    {
        $this->country = preg_match('/^[A-Z][A-Z0-9]$/', $this->country) ? $this->country : '';
        session()->put('admin.visits.country', $this->country);
    }

    /**
     * Narrow the page to a country; the same one again opens it back up.
     */
    public function chooseCountry(string $code): void
    {
        $this->country = $code === $this->country ? '' : $code;
        $this->updatedCountry();
    }

    /**
     * @return array<string, string> country names by code, in alphabetical order
     */
    #[Computed]
    public function countryChoices(): array
    {
        return VisitStats::knownCountries()
            ->when($this->country !== '', fn ($codes) => $codes->push($this->country))
            ->unique()
            ->mapWithKeys(fn (string $code): array => [$code => Country::name($code)])
            ->sort()
            ->all();
    }
}
