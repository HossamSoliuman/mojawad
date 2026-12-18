<?php

namespace App\Services;

use App\Models\Tilawa;
use App\Models\VideoClip;
use App\Support\ShortEdit;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Times the words of a short as it is cut: the cut audio is transcribed,
 * aligned to the mushaf and every word is stored in recitation time, so the
 * subtitles stay in place when the cut is changed afterwards.
 */
class ShortSubtitles
{
    public function __construct(
        private ShortAudio $audio,
        private RecitationTranscriber $transcriber,
        private WordOnsets $onsets,
    ) {}

    /**
     * @return array{surah: ?int, words: list<array{text: string, start: float, end: float, ayah: int, br: bool}>, covered: array{0: float, 1: float}, state: string}
     */
    public function generate(VideoClip $clip): array
    {
        $tilawa = $clip->tilawa ?? throw new RuntimeException('The tilawa for this clip no longer exists.');
        $edit = ShortEdit::forClip($clip);
        $copy = $this->audio->transcriptionCopy($tilawa, $edit);

        try {
            $phrases = $this->transcriber->transcribe($copy, 0.0, $edit->length());
        } finally {
            @unlink($copy);
        }

        $surahs = array_values(array_map('intval', $tilawa->surahs ?: array_filter([$tilawa->surah_number])));
        $aligner = new QuranPhraseAligner((float) config('clips.auto.min_match_score'), (int) config('clips.auto.max_cue_words'));
        $segments = $aligner->align($surahs, $phrases);

        $words = [];

        foreach ($segments as $segment) {
            foreach ($segment['words'] ?? [] as $word) {
                $start = $edit->toSource($word['start']);
                $end = max($start + 0.05, $edit->toSource(max($word['start'], $word['end'] - 0.001)) + 0.001);

                $words[] = ['text' => $word['text'], 'start' => round($start, 3), 'end' => round($end, 3), 'ayah' => $word['ayah'], 'br' => $word['br']];
            }
        }

        if ($words === []) {
            throw new RuntimeException('No ayat were recognised in this short.');
        }

        $words = $this->retime($tilawa, $words, $edit->in, $edit->out);
        $surah = collect($segments)->pluck('surah')->filter()->first();

        return [
            'surah' => $surah ?? $tilawa->surah_number,
            'words' => $words,
            'covered' => [$edit->in, $edit->out],
            'state' => 'ready',
        ];
    }

    /**
     * Move timed words onto the reciter's pauses in the source recitation,
     * so each one starts no later than the reciter does.
     *
     * @template TWord of array{start: float, end: float, br?: bool}
     *
     * @param  list<TWord>  $words  in recitation time
     * @return list<TWord>
     */
    public function retime(Tilawa $tilawa, array $words, float $from, float $to): array
    {
        return $this->onsets->refine(
            Storage::disk(config('clips.disk'))->path((string) $tilawa->audio_path),
            $words,
            $from,
            $to,
        );
    }
}
