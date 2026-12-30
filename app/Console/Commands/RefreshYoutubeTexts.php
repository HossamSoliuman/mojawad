<?php

namespace App\Console\Commands;

use App\Exceptions\YoutubeException;
use App\Models\Delivery;
use App\Services\YoutubePublisher;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class RefreshYoutubeTexts extends Command
{
    /**
     * @var string
     */
    protected $signature = 'youtube:refresh-texts {video?* : YouTube ids of the videos, or every scheduled one when left out}';

    /**
     * @var string
     */
    protected $description = 'Write the title, description and tags of uploaded videos on YouTube again';

    public function handle(YoutubePublisher $publisher): int
    {
        $ids = $this->argument('video');

        $deliveries = Delivery::query()
            ->posted()
            ->where('channel', 'youtube')
            ->whereNotNull('external_id')
            ->when($ids !== [], fn (Builder $q) => $q->whereIn('external_id', $ids), fn (Builder $q) => $q->where('published_at', '>', now()))
            ->with('contentItem.subject')
            ->orderBy('id')
            ->get();

        $failed = false;

        foreach ($deliveries as $delivery) {
            try {
                $this->info($delivery->external_id.'  '.$publisher->refreshTexts($delivery));
            } catch (YoutubeException $exception) {
                $failed = true;
                $this->error($delivery->external_id.'  '.$exception->getMessage());
            }
        }

        $this->line($deliveries->count().' found.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
