<?php

namespace App\Console\Commands;

use App\Models\VideoClip;
use App\Services\ShortReader;
use App\Services\ShortTexts;
use App\Support\ShortPassage;
use Illuminate\Console\Command;

class ReadShortWords extends Command
{
    /**
     * @var string
     */
    protected $signature = 'clips:read-words {clips?* : Clip ids, or every short whose words were never read when left out}';

    /**
     * @var string
     */
    protected $description = 'Have the words of finished shorts read, so their titles and descriptions follow the ayat';

    public function handle(ShortReader $reader, ShortTexts $texts): int
    {
        $ids = array_map('intval', $this->argument('clips'));
        $failed = false;

        $clips = VideoClip::query()
            ->with('tilawa.qari')
            ->when($ids !== [], fn ($query) => $query->whereKey($ids))
            ->whereNotNull('subtitles')
            ->orderBy('id')
            ->lazy()
            ->filter(fn (VideoClip $clip): bool => ! empty($clip->subtitles['words']) && ($ids !== [] || empty($clip->subtitles['plain'])));

        foreach ($clips as $clip) {
            $reading = $reader->read(ShortPassage::of((int) ($clip->subtitles['surah'] ?? 0) ?: null, $clip->subtitles['words']));

            if ($reading->plain === []) {
                $failed = true;
                $this->error("{$clip->id}  could not be read.");

                continue;
            }

            $clip->refresh();
            $clip->update(['subtitles' => array_merge((array) $clip->subtitles, ['plain' => $reading->plain, 'title' => $reading->title])]);
            $this->info("{$clip->id}  ".$texts->title($clip));
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
