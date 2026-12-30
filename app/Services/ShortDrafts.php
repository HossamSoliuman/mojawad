<?php

namespace App\Services;

use App\Models\Tilawa;
use App\Models\User;
use App\Models\VideoClip;
use App\Support\ShortEdit;
use App\Support\ShortLook;
use Illuminate\Support\Collection;

/**
 * Shorts being put together in the editor. A draft is a clip in the "draft"
 * status: it waits in Make until it is sent to be rendered.
 */
class ShortDrafts
{
    /** How long a new draft's first cut runs, in seconds. */
    public const FIRST_CUT = 40.0;

    public function __construct(private ShortBackgrounds $backgrounds) {}

    /**
     * Open a new draft on a recitation, over the stretch picked for it or a
     * first cut to start from. It gets the next library photo in turn.
     */
    public function start(Tilawa $tilawa, User $owner, ?ShortEdit $picked = null): VideoClip
    {
        $edit = $picked ?? $this->firstCut($tilawa);
        $seed = (int) VideoClip::query()->whereIn('template', ['mosque', 'still'])->count();

        return VideoClip::create([
            'tilawa_id' => $tilawa->id,
            'created_by' => $owner->id,
            'template' => 'still',
            'clip_start' => $edit->in,
            'clip_duration' => (int) round($edit->length()),
            'status' => 'draft',
            'edit' => array_merge(
                ShortLook::defaults($tilawa, $this->backgrounds->resolveKey(null, $tilawa, $seed)),
                $edit->toArray(),
                $picked === null ? [] : ['picked' => true],
            ),
        ]);
    }

    /**
     * Every draft in the order they are worked through: the drafts of one
     * recitation together, oldest first.
     *
     * @return Collection<int, int>
     */
    public function ids(): Collection
    {
        return VideoClip::query()
            ->where('status', 'draft')
            ->orderBy('id')
            ->get(['id', 'tilawa_id'])
            ->groupBy('tilawa_id')
            ->flatten(1)
            ->pluck('id');
    }

    /**
     * The draft to open after this one: the next of the same recitation, else
     * the next in line, else the first.
     */
    public function after(VideoClip $clip): ?int
    {
        $drafts = VideoClip::query()
            ->where('status', 'draft')
            ->whereKeyNot($clip->id)
            ->orderBy('id')
            ->get(['id', 'tilawa_id']);
        $siblings = $drafts->where('tilawa_id', $clip->tilawa_id);
        $next = $siblings->firstWhere('id', '>', $clip->id)
            ?? $siblings->first()
            ?? $drafts->firstWhere('id', '>', $clip->id)
            ?? $drafts->first();

        return $next?->id;
    }

    /**
     * Starts where the last short of the recitation ended, so shorts move
     * through it.
     */
    private function firstCut(Tilawa $tilawa): ShortEdit
    {
        $duration = (float) $tilawa->duration;
        $lastEnd = (float) $tilawa->clips()
            ->get(['clip_start', 'clip_duration', 'edit'])
            ->map(fn (VideoClip $clip) => ShortEdit::forClip($clip)->out)
            ->max();

        $in = $lastEnd > 0 && $lastEnd + 20 < $duration ? $lastEnd + 0.5 : 0.0;

        return ShortEdit::make($in, $in + self::FIRST_CUT, [], $duration);
    }
}
