<?php

namespace App\Services;

use App\Models\PageView;
use App\Models\Tilawa;
use App\Models\Visit;
use App\Models\VisitEvent;
use App\Support\Country;
use App\Support\VisitClient;
use App\Support\VisitSource;
use Illuminate\Support\Collection;

/**
 * Writes down the batches the browser sends during a visit.
 */
class VisitRecorder
{
    private const TIMINGS = ['ready_ms', 'ttfb_ms', 'fcp_ms', 'lcp_ms', 'inp_ms', 'cls'];

    /**
     * @param  array<string, mixed>  $batch  a validated StoreVisitRequest
     */
    public function record(array $batch, string $userAgent, ?string $country): void
    {
        $client = new VisitClient($userAgent, (bool) ($batch['touch'] ?? false));

        if ($client->isBot()) {
            return;
        }

        $visit = Visit::query()->firstWhere('key', $batch['visit']) ?? $this->open($batch, $client, $country);

        if ($visit === null) {
            return;
        }

        $tilawat = $this->knownTilawat($batch);

        $grown = $this->recordPages($visit, $batch['pages'] ?? []);
        $grown['listen_seconds'] = $this->recordListening($visit, $batch['listened'] ?? [], $tilawat);
        $grown['plays'] = $this->recordEvents($visit, $batch['events'] ?? [], $tilawat);

        Visit::query()->whereKey($visit->id)->incrementEach($grown, ['last_seen_at' => now()]);
    }

    /**
     * A visit starts with a page; a batch without one for a visit that was
     * never opened has nothing to hang on to.
     *
     * @param  array<string, mixed>  $batch
     */
    private function open(array $batch, VisitClient $client, ?string $country): ?Visit
    {
        $landing = $batch['pages'][0]['path'] ?? null;

        if ($landing === null) {
            return null;
        }

        return Visit::query()->createOrFirst(['key' => $batch['visit']], [
            'visitor' => $batch['visitor'],
            'is_returning' => Visit::query()->where('visitor', $batch['visitor'])->exists(),
            'country' => Country::resolve($country, $batch['timezone'] ?? null),
            'device' => $client->device(),
            'os' => $client->system(),
            'browser' => $client->browser(),
            'source' => VisitSource::resolve($batch['source'] ?? null, $batch['referrer'] ?? null),
            'campaign' => $batch['campaign'] ?? null,
            'landing_path' => $landing,
            'day' => $this->day(),
            'hour' => now(config('visits.timezone'))->hour,
            'local_hour' => $batch['hour'] ?? null,
            'started_at' => now(),
            'last_seen_at' => now(),
        ]);
    }

    /**
     * The browser sends the running total of each page, so a batch that comes
     * twice or out of order never counts the same seconds again.
     *
     * @param  list<array<string, mixed>>  $pages
     * @return array{pages: int, active_seconds: int}
     */
    private function recordPages(Visit $visit, array $pages): array
    {
        $grown = ['pages' => 0, 'active_seconds' => 0];

        foreach ($pages as $page) {
            $view = PageView::query()->createOrFirst(['key' => $page['key']], [
                'visit_id' => $visit->id,
                'country' => $visit->country,
                'device' => $visit->device,
                'path' => $page['path'],
                'soft' => (bool) ($page['soft'] ?? false),
                'active_seconds' => 0,
                'day' => $this->day(),
                'viewed_at' => now(),
            ]);

            if ((int) $view->visit_id !== $visit->id) {
                continue;
            }

            $more = max(0, (int) ($page['seconds'] ?? 0) - (int) $view->active_seconds);

            $view->active_seconds += $more;
            $view->fill(array_filter(
                array_intersect_key($page, array_flip(self::TIMINGS)),
                fn (mixed $timing): bool => $timing !== null,
            ))->save();

            $grown['pages'] += (int) $view->wasRecentlyCreated;
            $grown['active_seconds'] += $more;
        }

        return $grown;
    }

    /**
     * @param  list<array{tilawa?: ?int, seconds: int}>  $stretches
     * @param  Collection<int, int>  $tilawat
     */
    private function recordListening(Visit $visit, array $stretches, Collection $tilawat): int
    {
        $total = 0;

        foreach ($stretches as $stretch) {
            $tilawa = $stretch['tilawa'] ?? null;

            if ($tilawa !== null && ! $tilawat->has($tilawa)) {
                continue;
            }

            VisitEvent::query()->firstOrCreate([
                'visit_id' => $visit->id,
                'name' => VisitEvent::LISTEN,
                'tilawa_id' => $tilawa,
                'label' => $tilawa === null ? VisitEvent::RADIO : null,
            ], [
                'country' => $visit->country,
                'value' => 0,
                'day' => $this->day(),
                'happened_at' => now(),
            ])->increment('value', $stretch['seconds']);

            $total += $stretch['seconds'];
        }

        return $total;
    }

    /**
     * @param  list<array<string, mixed>>  $events
     * @param  Collection<int, int>  $tilawat
     * @return int how many of them were plays
     */
    private function recordEvents(Visit $visit, array $events, Collection $tilawat): int
    {
        $plays = 0;

        foreach ($events as $event) {
            $tilawa = $event['tilawa'] ?? null;

            if ($tilawa !== null && ! $tilawat->has($tilawa)) {
                continue;
            }

            VisitEvent::query()->create([
                'visit_id' => $visit->id,
                'country' => $visit->country,
                'name' => $event['name'],
                'tilawa_id' => $tilawa,
                'label' => $event['label'] ?? null,
                'path' => $event['path'] ?? null,
                'value' => $event['value'] ?? null,
                'day' => $this->day(),
                'happened_at' => now(),
            ]);

            $plays += (int) ($event['name'] === VisitEvent::PLAY);
        }

        return $plays;
    }

    /**
     * The recitations named in the batch that exist, keyed by id.
     *
     * @param  array<string, mixed>  $batch
     * @return Collection<int, int>
     */
    private function knownTilawat(array $batch): Collection
    {
        $ids = collect($batch['listened'] ?? [])->concat($batch['events'] ?? [])->pluck('tilawa')->filter()->unique();

        return $ids->isEmpty() ? collect() : Tilawa::query()->whereKey($ids)->pluck('id', 'id');
    }

    private function day(): string
    {
        return now(config('visits.timezone'))->toDateString();
    }
}
