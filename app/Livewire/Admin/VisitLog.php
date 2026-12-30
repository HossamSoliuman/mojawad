<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\ScopesVisits;
use App\Models\Visit;
use App\Models\VisitEvent;
use App\Services\VisitJourney;
use App\Services\VisitStats;
use App\Support\PageTitles;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as Rows;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The visits one by one, those on the site at this moment first. Each opens
 * into its own story: what the visitor did, and how the site answered.
 */
class VisitLog extends Component
{
    use ScopesVisits;

    public const FILTERS = ['all', 'live', 'listened', 'trouble'];

    private const PAGE_SIZE = 25;

    #[Url(except: 'all')]
    public string $filter = 'all';

    public int $shown = self::PAGE_SIZE;

    public ?int $opened = null;

    public function mount(): void
    {
        $this->show($this->filter);
    }

    public function show(string $filter): void
    {
        $this->filter = in_array($filter, self::FILTERS, true) ? $filter : 'all';
        $this->shown = self::PAGE_SIZE;
        $this->opened = null;
    }

    public function showMore(): void
    {
        $this->shown = min(500, $this->shown + self::PAGE_SIZE);
    }

    public function toggle(int $visit): void
    {
        $this->opened = $this->opened === $visit ? null : $visit;
    }

    /**
     * One more than is shown, which tells whether there are others.
     *
     * @return Collection<int, Visit>
     */
    #[Computed]
    public function visits(): Collection
    {
        return Visit::query()
            ->with('lastPage')
            ->withCount(['events as troubles' => fn (Builder $events) => $events->whereIn('name', VisitEvent::PROBLEMS)])
            ->when($this->country !== '', fn (Builder $query) => $query->where('country', $this->country))
            ->when($this->filter === 'live', fn (Builder $query) => $query->live())
            ->when($this->filter === 'listened', fn (Builder $query) => $query->where('listen_seconds', '>', 0))
            ->when($this->filter === 'trouble', fn (Builder $query) => $query->whereHas('events', fn (Builder $events) => $events->whereIn('name', VisitEvent::PROBLEMS)))
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->limit($this->shown + 1)
            ->get();
    }

    /**
     * @return array<string, string> keyed by path
     */
    #[Computed]
    public function titles(): array
    {
        return PageTitles::for($this->visits->map(fn (Visit $visit): string => $visit->lastPage?->path ?? $visit->landing_path));
    }

    /**
     * @return list<array{key: string, icon: string, did: ?string, detail: ?string, answer: ?string, rating: ?string}>
     */
    #[Computed]
    public function journey(): array
    {
        $visit = $this->opened ? Visit::query()->find($this->opened) : null;

        return $visit ? VisitJourney::of($visit) : [];
    }

    #[Computed]
    public function live(): Rows
    {
        return VisitStats::live();
    }

    public static function filterName(string $filter): string
    {
        return match ($filter) {
            'live' => __('Here now'),
            'listened' => __('Listened'),
            'trouble' => __('Met a problem'),
            default => __('All'),
        };
    }

    public function render(): View
    {
        return view('livewire.admin.visit-log');
    }
}
