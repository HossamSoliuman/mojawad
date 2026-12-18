<?php

namespace App\Console\Commands;

use App\Models\VideoClip;
use App\Services\ShortSubtitles;
use App\Support\ShortEdit;
use Illuminate\Console\Command;

class RetimeShortSubtitles extends Command
{
    protected $signature = 'clips:retime-subtitles
                            {clips?* : Clip ids (defaults to every draft with timed words)}
                            {--render : Render the given clips again afterwards}';

    protected $description = 'Move the timed words of shorts onto the reciter\'s pauses without transcribing them again';

    public function handle(ShortSubtitles $subtitles): int
    {
        $ids = array_map('intval', $this->argument('clips'));
        $clips = VideoClip::query()
            ->with('tilawa')
            ->when($ids !== [], fn ($query) => $query->whereKey($ids), fn ($query) => $query->where('status', 'draft'))
            ->get();

        foreach ($clips as $clip) {
            $data = (array) $clip->subtitles;
            $words = $data['words'] ?? null;

            if (! is_array($words) || $words === [] || $clip->tilawa === null) {
                $this->warn("Clip {$clip->id} has no timed words, skipped.");

                continue;
            }

            $edit = ShortEdit::forClip($clip);
            [$from, $to] = $data['covered'] ?? [$edit->in, $edit->out];
            $retimed = $subtitles->retime($clip->tilawa, $words, (float) $from, (float) $to);
            $moved = count(array_filter($words, fn (array $word, int $index) => abs($word['start'] - $retimed[$index]['start']) >= 0.01, ARRAY_FILTER_USE_BOTH));

            $clip->update(['subtitles' => array_merge($data, ['words' => $retimed])]);
            $this->info("Clip {$clip->id}: {$moved} of ".count($words).' words start earlier.');

            if ($this->option('render') && $clip->status !== 'draft') {
                $clip->requeue();
            }
        }

        return self::SUCCESS;
    }
}
