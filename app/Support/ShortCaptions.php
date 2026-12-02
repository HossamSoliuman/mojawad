<?php

namespace App\Support;

/**
 * Lays the timed words of a recitation onto a short: words kept by the cut
 * move to the short's own time, words that were cut out are dropped, and the
 * rest are grouped into the lines shown on screen.
 */
final class ShortCaptions
{
    /** A gap this long inside a run of words starts a new line. */
    private const LINE_GAP = 1.6;

    /**
     * @param  list<array{text: string, start: float, end: float, br?: bool}>  $words  in recitation time
     * @return list<list<array{text: string, start: float, end: float}>> lines in short time
     */
    public static function lines(array $words, ShortEdit $edit, int $perLine): array
    {
        $runs = [];
        $run = [];
        $previousEnd = null;

        foreach ($words as $word) {
            $span = $edit->outputSpan((float) $word['start'], (float) $word['end']);

            if ($span === null || trim((string) $word['text']) === '') {
                continue;
            }

            if ($run !== [] && $previousEnd !== null && $span[0] - $previousEnd > self::LINE_GAP) {
                $runs[] = $run;
                $run = [];
            }

            $run[] = ['text' => trim((string) $word['text']), 'start' => $span[0], 'end' => max($span[1], $span[0] + 0.05)];
            $previousEnd = $span[1];

            if (! empty($word['br'])) {
                $runs[] = $run;
                $run = [];
            }
        }

        if ($run !== []) {
            $runs[] = $run;
        }

        $lines = [];

        foreach ($runs as $run) {
            array_push($lines, ...self::split($run, max(1, $perLine)));
        }

        return $lines;
    }

    /**
     * Split a run into as few lines of at most $perLine words as possible,
     * as evenly as possible.
     *
     * @param  list<array{text: string, start: float, end: float}>  $run
     * @return list<list<array{text: string, start: float, end: float}>>
     */
    private static function split(array $run, int $perLine): array
    {
        $count = count($run);
        $parts = (int) ceil($count / $perLine);
        $lines = [];
        $from = 0;

        for ($part = 1; $part <= $parts; $part++) {
            $to = (int) round($part * $count / $parts);
            $lines[] = array_slice($run, $from, $to - $from);
            $from = $to;
        }

        return array_values(array_filter($lines));
    }
}
