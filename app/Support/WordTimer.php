<?php

namespace App\Support;

/**
 * Times every word of a recited phrase. Word times the transcript heard are
 * trusted when they line up with the mushaf words; otherwise the phrase time
 * is shared by how long each word takes to recite (letters, madd marks and
 * the held last word) and the reciter's pauses inside the phrase become word
 * boundaries.
 */
final class WordTimer
{
    /** The least time a word can take, in seconds. */
    private const MIN_WORD = 0.06;

    /** How far an estimated boundary may move to land on a pause. */
    private const PAUSE_REACH = 2.0;

    /** How far heard word times may stray outside the phrase. */
    private const HEARD_SLACK = 0.5;

    /**
     * @param  list<string>  $texts  the mushaf words in order
     * @param  list<float>  $pauses  pause midpoints inside the phrase
     * @param  list<array{start: float, end: float, text: string}>  $heard  word times from the transcript
     * @return list<array{start: float, end: float}>
     */
    public function time(array $texts, float $start, float $end, array $pauses = [], array $heard = []): array
    {
        $count = count($texts);

        if ($count === 0) {
            return [];
        }

        $end = max($end, $start + self::MIN_WORD * $count);
        $weights = array_map(fn (string $text, int $index) => $this->weight($text, $index === $count - 1), $texts, array_keys($texts));

        $anchors = $this->heardAnchors($texts, $start, $end, $heard)
            ?? $this->pauseAnchors($weights, $start, $end, $pauses);

        $anchors[0] = $start;
        $anchors[$count] = $end;
        ksort($anchors);

        $bounds = $this->distribute($this->monotonic($anchors, $count), $weights);
        $times = [];

        for ($index = 0; $index < $count; $index++) {
            $times[] = ['start' => round($bounds[$index], 2), 'end' => round($bounds[$index + 1], 2)];
        }

        return $times;
    }

    /**
     * How long a word tends to take: its letters, more for every madd, and
     * the last word of a phrase is held.
     */
    public function weight(string $text, bool $last = false): float
    {
        $letters = strlen(ArabicSkeleton::of($text));
        $madd = (int) preg_match_all('/[\x{0653}\x{06E4}]/u', $text);
        $dagger = (int) preg_match_all('/\x{0670}/u', $text);

        return 0.6 + max(1, $letters) + 2.5 * $madd + 0.8 * $dagger + ($last ? 3.0 : 0.0);
    }

    /**
     * Word starts taken from the heard words, matched to the mushaf words by
     * their consonants. Null when too few match or the times make no sense.
     *
     * @param  list<string>  $texts
     * @param  list<array{start: float, end: float, text: string}>  $heard
     * @return array<int, float>|null
     */
    private function heardAnchors(array $texts, float $start, float $end, array $heard): ?array
    {
        $heard = array_values(array_filter(
            $heard,
            fn (array $word) => isset($word['start'], $word['end'], $word['text'])
                && $word['start'] >= $start - self::HEARD_SLACK
                && $word['end'] <= $end + self::HEARD_SLACK
                && $word['end'] >= $word['start'],
        ));

        if (count($texts) < 2 || $heard === []) {
            return null;
        }

        $pairs = $this->match(
            array_map(ArabicSkeleton::of(...), $texts),
            array_map(fn (array $word) => ArabicSkeleton::of((string) $word['text']), $heard),
        );

        if (count($pairs) < max(2, (int) ceil(count($texts) * 0.5))) {
            return null;
        }

        $anchors = [];

        foreach ($pairs as [$wordIndex, $heardIndex]) {
            if ($wordIndex > 0) {
                $anchors[$wordIndex] = min($end, max($start, (float) $heard[$heardIndex]['start']));
            }
        }

        return $anchors;
    }

    /**
     * Pauses inside the phrase as boundaries: each one replaces the nearest
     * boundary the weights would put there.
     *
     * @param  list<float>  $weights
     * @param  list<float>  $pauses
     * @return array<int, float>
     */
    private function pauseAnchors(array $weights, float $start, float $end, array $pauses): array
    {
        $count = count($weights);
        $estimates = $this->distribute([0 => $start, $count => $end], $weights);
        $anchors = [];
        $lastBoundary = 0;

        sort($pauses);

        foreach ($pauses as $pause) {
            if ($pause <= $start || $pause >= $end) {
                continue;
            }

            $best = null;

            for ($boundary = $lastBoundary + 1; $boundary < $count; $boundary++) {
                $distance = abs($estimates[$boundary] - $pause);

                if ($distance <= self::PAUSE_REACH && ($best === null || $distance < abs($estimates[$best] - $pause))) {
                    $best = $boundary;
                }
            }

            if ($best !== null) {
                $anchors[$best] = $pause;
                $lastBoundary = $best;
            }
        }

        return $anchors;
    }

    /**
     * Drop anchors that would run backwards or leave a word no time.
     *
     * @param  array<int, float>  $anchors  sorted by boundary, holding 0 and $count
     * @return array<int, float>
     */
    private function monotonic(array $anchors, int $count): array
    {
        $end = $anchors[$count];
        $kept = [0 => $anchors[0]];
        $lastBoundary = 0;

        foreach ($anchors as $boundary => $time) {
            if ($boundary === 0 || $boundary === $count) {
                continue;
            }

            $roomBefore = $time - $kept[$lastBoundary] >= self::MIN_WORD * ($boundary - $lastBoundary);
            $roomAfter = $end - $time >= self::MIN_WORD * ($count - $boundary);

            if ($roomBefore && $roomAfter) {
                $kept[$boundary] = $time;
                $lastBoundary = $boundary;
            }
        }

        $kept[$count] = $end;

        return $kept;
    }

    /**
     * Fill every boundary between the anchors by the words' weights.
     *
     * @param  array<int, float>  $anchors
     * @param  list<float>  $weights
     * @return array<int, float>
     */
    private function distribute(array $anchors, array $weights): array
    {
        $boundaries = array_keys($anchors);
        $bounds = [];

        for ($k = 0; $k < count($boundaries) - 1; $k++) {
            $from = $boundaries[$k];
            $to = $boundaries[$k + 1];
            $total = array_sum(array_slice($weights, $from, $to - $from)) ?: 1.0;
            $cursor = $anchors[$from];
            $span = $anchors[$to] - $anchors[$from];

            for ($index = $from; $index < $to; $index++) {
                $bounds[$index] = $cursor;
                $cursor += $span * $weights[$index] / $total;
            }

            $bounds[$to] = $anchors[$to];
        }

        ksort($bounds);

        return $bounds;
    }

    /**
     * Pair mushaf words with heard words in order (global alignment on
     * consonant similarity). Only confident pairs come back.
     *
     * @param  list<string>  $words
     * @param  list<string>  $heard
     * @return list<array{0: int, 1: int}>
     */
    private function match(array $words, array $heard): array
    {
        $rows = count($words);
        $cols = count($heard);
        $gap = -0.4;
        $score = [];
        $move = [];

        for ($i = 0; $i <= $rows; $i++) {
            $score[$i][0] = $gap * $i;
            $move[$i][0] = 'u';
        }

        for ($j = 0; $j <= $cols; $j++) {
            $score[0][$j] = $gap * $j;
            $move[0][$j] = 'l';
        }

        $similar = [];

        for ($i = 1; $i <= $rows; $i++) {
            for ($j = 1; $j <= $cols; $j++) {
                $similar[$i][$j] = ArabicSkeleton::similarity($words[$i - 1], $heard[$j - 1]);
                $diagonal = $score[$i - 1][$j - 1] + ($similar[$i][$j] >= 0.5 ? $similar[$i][$j] : -0.6);
                $up = $score[$i - 1][$j] + $gap;
                $left = $score[$i][$j - 1] + $gap;

                [$score[$i][$j], $move[$i][$j]] = match (true) {
                    $diagonal >= $up && $diagonal >= $left => [$diagonal, 'd'],
                    $up >= $left => [$up, 'u'],
                    default => [$left, 'l'],
                };
            }
        }

        $pairs = [];
        $i = $rows;
        $j = $cols;

        while ($i > 0 && $j > 0) {
            if ($move[$i][$j] === 'd') {
                if ($similar[$i][$j] >= 0.5) {
                    $pairs[] = [$i - 1, $j - 1];
                }

                $i--;
                $j--;
            } elseif ($move[$i][$j] === 'u') {
                $i--;
            } else {
                $j--;
            }
        }

        return array_reverse($pairs);
    }
}
