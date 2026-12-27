<?php

namespace App\Services;

use App\Models\ContentItem;
use App\Models\Qari;
use App\Models\Tilawa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Chooses which recitations to make long videos and shorts from next, so the
 * output stays varied across qaris and surahs.
 */
class RecitationSuggester
{
    /** Stages of a piece that is still on its way out. */
    private const QUEUED = ['make', 'failed', 'review', 'ready', 'scheduled'];

    /** The most picks one qari gets in a suggestion, while others are left. */
    private const LONG_VIDEOS_PER_QARI = 2;

    private const SHORTS_PER_QARI = 3;

    /**
     * Recitations that have no long video yet.
     *
     * @return Builder<Tilawa>
     */
    public function longVideoPool(): Builder
    {
        return Tilawa::query()->whereNull('production_stage')->whereDoesntHave('longVideo');
    }

    /**
     * Live recitations long enough to hold a short.
     *
     * @return Builder<Tilawa>
     */
    public function shortPool(): Builder
    {
        return Tilawa::query()->where('status', 'active')->where('duration', '>=', AutoShortQueue::MIN_TILAWA_SECONDS);
    }

    /**
     * Longest waiting recitations first, preferring a surah with no long
     * video yet.
     *
     * @param  Builder<Tilawa>  $pool
     * @param  list<int>  $picked  recitations already chosen, counted but not returned
     * @return list<int>
     */
    public function longVideos(Builder $pool, int $count, array $picked = []): array
    {
        $candidates = $pool
            ->whereNotIn('id', $picked)
            ->select(['id', 'qari_id', 'surah_number'])
            ->oldest()
            ->oldest('id')
            ->get();

        $used = Tilawa::query()->where(fn (Builder $q) => $q->whereNotNull('production_stage')->orWhereIn('id', $picked));

        return $this->spread($candidates, 'long_video', $count, self::LONG_VIDEOS_PER_QARI, $picked, $used);
    }

    /**
     * Recitations with the fewest shorts first, then the most played,
     * preferring a surah not cut into a short yet.
     *
     * @param  Builder<Tilawa>  $pool
     * @param  list<int>  $picked  recitations already chosen, counted but not returned
     * @return list<int>
     */
    public function shorts(Builder $pool, int $count, array $picked = []): array
    {
        $candidates = $pool
            ->whereNotIn('id', $picked)
            ->select(['id', 'qari_id', 'surah_number'])
            ->withCount('clips')
            ->orderBy('clips_count')
            ->orderByDesc('plays_count')
            ->orderBy('id')
            ->get();

        $used = Tilawa::query()->where(fn (Builder $q) => $q->whereHas('clips')->orWhereIn('id', $picked));

        return $this->spread($candidates, 'short', $count, self::SHORTS_PER_QARI, $picked, $used);
    }

    /**
     * How many pieces of a type each qari still has on their way out.
     *
     * @return array<int, int>
     */
    public function queuedPerQari(string $type): array
    {
        return ContentItem::query()
            ->ofType($type)
            ->whereIn('stage', self::QUEUED)
            ->whereNotNull('qari_id')
            ->selectRaw('qari_id, count(*) as total')
            ->groupBy('qari_id')
            ->pluck('total', 'qari_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * Each pick goes to the qari with the fewest pieces on their way out,
     * then the one not served for the longest, and no qari gets more than
     * their share while others are left.
     *
     * @param  Collection<int, Tilawa>  $candidates  in order of preference
     * @param  list<int>  $picked
     * @param  Builder<Tilawa>  $used  recitations whose surahs count as covered
     * @return list<int>
     */
    private function spread(Collection $candidates, string $type, int $count, int $perQari, array $picked, Builder $used): array
    {
        $pools = $candidates->groupBy('qari_id');
        $load = $this->queuedPerQari($type);
        $lastMade = $this->lastMadePerQari($type);
        $usedSurahs = $used->whereNotNull('surah_number')->pluck('surah_number')->flip()->all();
        $rank = Qari::query()->ordered()->pluck('id')->flip();

        foreach (Tilawa::query()->whereIn('id', $picked)->pluck('qari_id') as $qariId) {
            $load[$qariId] = ($load[$qariId] ?? 0) + 1;
        }

        $added = [];
        $taken = [];

        while (count($added) < $count && $pools->isNotEmpty()) {
            $open = $pools->keys()->filter(fn ($id) => ($taken[$id] ?? 0) < $perQari);
            $qariId = ($open->isEmpty() ? $pools->keys() : $open)
                ->sortBy(fn ($id) => [$load[$id] ?? 0, $lastMade[$id] ?? '', $rank[$id] ?? PHP_INT_MAX])
                ->first();

            $pool = $pools->get($qariId);
            $fewest = (int) $pool->min('clips_count');
            $choice = $pool->first(fn (Tilawa $tilawa) => (int) $tilawa->clips_count === $fewest && ! isset($usedSurahs[$tilawa->surah_number])) ?? $pool->first();

            $added[] = $choice->id;
            $taken[$qariId] = ($taken[$qariId] ?? 0) + 1;
            $load[$qariId] = ($load[$qariId] ?? 0) + 1;

            if ($choice->surah_number !== null) {
                $usedSurahs[$choice->surah_number] = true;
            }

            $rest = $pool->reject(fn (Tilawa $tilawa) => $tilawa->id === $choice->id)->values();

            if ($rest->isEmpty()) {
                $pools->forget($qariId);
            } else {
                $pools->put($qariId, $rest);
            }
        }

        return $added;
    }

    /**
     * When each qari last had a piece of a type started.
     *
     * @return array<int, string>
     */
    private function lastMadePerQari(string $type): array
    {
        return ContentItem::query()
            ->ofType($type)
            ->whereNotNull('qari_id')
            ->selectRaw('qari_id, max(created_at) as last_made')
            ->groupBy('qari_id')
            ->pluck('last_made', 'qari_id')
            ->map(fn ($date) => (string) $date)
            ->all();
    }
}
