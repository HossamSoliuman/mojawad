<?php

namespace App\Support;

use App\Models\VideoClip;

/**
 * The words of the Quran heard in a short, in mushaf order and each one once:
 * a reciter goes back over a phrase many times, and a text that quotes the
 * short must not.
 */
final class ShortPassage
{
    /** Marks a reader may stop at. The two that forbid or split a stop are left out. */
    private const STOPS = '/[\x{06D6}\x{06D7}\x{06D8}\x{06DA}]/u';

    /** How many words ahead are compared to tell where in the ayah the reciter is. */
    private const LOOK_AHEAD = 6;

    /**
     * @param  list<array{text: string, ayah: int, stop: bool, follows: bool}>  $words  `follows`: comes right after the word before it in the mushaf
     */
    private function __construct(
        public readonly ?int $surah,
        public readonly array $words,
    ) {}

    /**
     * The passage of a short as it is cut now.
     */
    public static function forClip(VideoClip $clip): self
    {
        $edit = ShortEdit::forClip($clip);
        $words = array_filter(
            (array) ($clip->subtitles['words'] ?? []),
            fn (array $word): bool => $edit->outputSpan((float) $word['start'], (float) $word['end']) !== null,
        );

        return self::of((int) ($clip->subtitles['surah'] ?? $clip->tilawa?->surah_number) ?: null, array_values($words));
    }

    /**
     * Words that are not in the surah (an opening basmala, a second surah) are
     * left out.
     *
     * @param  list<array{text: string, ayah?: int}>  $words
     */
    public static function of(?int $surah, array $words): self
    {
        if ($surah === null) {
            return new self(null, []);
        }

        $heard = array_map(fn (array $word): string => self::bare((string) $word['text']), $words);
        $ayat = [];
        $found = [];
        $previous = null;

        foreach ($words as $index => $word) {
            $ayah = (int) ($word['ayah'] ?? 0);

            if ($ayah < 1) {
                continue;
            }

            $ayat[$ayah] ??= self::split(QuranCorpus::range($surah, $ayah, $ayah)[0] ?? '');
            $expected = $previous !== null && $previous[0] === $ayah ? $previous[1] + 1 : 0;
            $position = self::locate($ayat[$ayah], array_slice($heard, $index, self::LOOK_AHEAD), $expected);

            if ($position !== null) {
                $found[$ayah][$position] = true;
                $previous = [$ayah, $position];
            }
        }

        ksort($found);
        $passage = [];
        $next = null;

        foreach ($found as $ayah => $positions) {
            ksort($positions);

            foreach (array_keys($positions) as $position) {
                $text = $ayat[$ayah][$position];
                $closes = $position === count($ayat[$ayah]) - 1;
                $passage[] = [
                    'text' => $text,
                    'ayah' => $ayah,
                    'stop' => $closes || preg_match(self::STOPS, $text) === 1,
                    'follows' => $next === [$ayah, $position],
                ];
                $next = $closes ? [$ayah + 1, 0] : [$ayah, $position + 1];
            }
        }

        return new self($surah, $passage);
    }

    public function isEmpty(): bool
    {
        return $this->words === [];
    }

    /**
     * @return array{0: int, 1: int}|null the first and the last ayah
     */
    public function ayat(): ?array
    {
        return $this->isEmpty() ? null : [$this->words[0]['ayah'], $this->words[count($this->words) - 1]['ayah']];
    }

    /**
     * @return list<string>
     */
    public function texts(): array
    {
        return array_column($this->words, 'text');
    }

    /**
     * The passage split where the short leaves words of the mushaf out.
     *
     * @return list<list<array{text: string, ayah: int, stop: bool, follows: bool}>>
     */
    public function stretches(): array
    {
        $stretches = [];

        foreach ($this->words as $word) {
            if ($stretches === [] || ! $word['follows']) {
                $stretches[] = [];
            }

            $stretches[count($stretches) - 1][] = $word;
        }

        return $stretches;
    }

    /**
     * Where the first of the heard words stands in its ayah: the place whose
     * next words match best, then the one closest to where the reciter was.
     *
     * @param  list<string>  $ayah
     * @param  list<string>  $heard
     */
    private static function locate(array $ayah, array $heard, int $expected): ?int
    {
        $best = null;

        foreach ($ayah as $position => $text) {
            $matching = 0;

            while (isset($heard[$matching], $ayah[$position + $matching]) && self::bare($ayah[$position + $matching]) === $heard[$matching]) {
                $matching++;
            }

            $rank = [$matching, -abs($position - $expected)];

            if ($matching > 0 && ($best === null || $rank > $best[0])) {
                $best = [$rank, $position];
            }
        }

        return $best[1] ?? null;
    }

    /**
     * @return list<string>
     */
    private static function split(string $ayah): array
    {
        return preg_split('/\s+/u', trim(str_replace(['۞', '۩'], '', $ayah)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * A word without the ornaments and the ayah number shown on screen.
     */
    private static function bare(string $word): string
    {
        return trim((string) preg_replace('/[\x{06DD}\x{06DE}\x{06E9}\x{0660}-\x{0669}\s]+/u', '', $word));
    }
}
