<?php

namespace App\Console\Commands;

use App\Models\ContentItem;
use App\Models\FacebookPost;
use App\Models\Tilawa;
use App\Models\VideoClip;
use App\Services\ContentSpine;
use Illuminate\Console\Command;

class SyncContentSpine extends Command
{
    /**
     * @var string
     */
    protected $signature = 'content:sync';

    /**
     * @var string
     */
    protected $description = 'Give every long video, short and post its content item and work out its stage again';

    public function handle(ContentSpine $spine): int
    {
        Tilawa::query()
            ->whereNotNull('production_stage')
            ->orWhereHas('longVideo')
            ->lazyById()
            ->each(fn (Tilawa $tilawa) => $spine->syncTilawa($tilawa));

        VideoClip::query()->with('tilawa')->lazyById()->each(fn (VideoClip $clip) => $spine->syncClip($clip));
        FacebookPost::query()->lazyById()->each(fn (FacebookPost $post) => $spine->syncPost($post));

        $counts = ContentItem::query()
            ->selectRaw('type, stage, count(*) as total')
            ->groupBy('type', 'stage')
            ->get()
            ->map(fn (ContentItem $row) => [$row->typeLabel(), $row->stageLabel(), $row->total]);

        $this->table([__('Type'), __('Stage'), __('Total')], $counts);

        return self::SUCCESS;
    }
}
