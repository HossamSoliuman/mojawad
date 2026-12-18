<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;

/**
 * Re-times transcript words on the reciter's pauses. Transcript word times
 * are rough and drift, often running late by a fraction of a second and by
 * more than a second after a breath. A pause in the audio is a quiet
 * stretch, and the word after it starts where the voice returns. Matched
 * pauses become anchors and the words between them are stretched to fit.
 * A word start is only ever moved earlier, so a subtitle never shows up
 * after the reciter has started its word.
 */
class WordOnsets
{
    /** Loudness is measured over frames this long, in seconds. */
    private const FRAME = 0.02;

    /** Sample rate the audio is decoded at for measuring. */
    private const RATE = 8000;

    /** The shortest quiet stretch taken as a pause between two words. */
    private const MIN_GAP = 0.25;

    /** A pause this long can be a breath at the end of a line. */
    private const BREATH = 0.3;

    /** Loud blips this short inside a pause do not end it. */
    private const BLIP = 0.04;

    /** How much earlier a word may move onto the end of a pause. */
    private const REACH_WORD = 0.8;

    /** How much earlier the first word of a line may move onto a breath. */
    private const REACH_LINE = 2.5;

    /** How far from the last word's end the pause after it may start. */
    private const REACH_END = 2.5;

    /** The least time a word can take, in seconds. */
    private const MIN_WORD = 0.06;

    /**
     * @template TWord of array{start: float, end: float, br?: bool}
     *
     * @param  list<TWord>  $words  in order, in the audio file's time
     * @return list<TWord>
     */
    public function refine(string $audioPath, array $words, float $from, float $to): array
    {
        if ($words === [] || $to - $from < 1 || ! is_file($audioPath)) {
            return $words;
        }

        return $this->retime($words, $this->gaps($audioPath, max(0.0, $from - 1), $to + 1));
    }

    /**
     * Quiet stretches of the audio between $from and $to as [start, end]
     * pairs in file time; the end is where the voice comes back.
     *
     * @return list<array{0: float, 1: float}>
     */
    public function gaps(string $audioPath, float $from, float $to): array
    {
        $result = Process::timeout(300)->run([
            config('youtube.ffmpeg_path'),
            '-hide_banner',
            '-loglevel', 'error',
            '-ss', (string) $from,
            '-t', (string) round($to - $from, 3),
            '-i', $audioPath,
            '-vn',
            '-ac', '1',
            '-ar', (string) self::RATE,
            '-f', 's16le',
            '-',
        ]);

        if (! $result->successful()) {
            return [];
        }

        return $this->quietStretches($this->levels($result->output()), $from);
    }

    /**
     * Match pauses to word starts, then move every word through the time
     * map the matches define. A pause anchors the word after it at the
     * moment the voice returns, and the word before it ends where the quiet
     * begins; the pause after the last word marks where it ends. Without a
     * pause at either edge, the transcript's own first start and last end
     * hold that edge in place.
     *
     * @template TWord of array{start: float, end: float, br?: bool}
     *
     * @param  list<TWord>  $words
     * @param  list<array{0: float, 1: float}>  $gaps
     * @return list<TWord>
     */
    public function retime(array $words, array $gaps): array
    {
        $count = count($words);

        if ($count === 0 || $gaps === []) {
            return $words;
        }

        $anchors = $this->startAnchors($words, $gaps, $used);
        $lastEnd = (float) $words[$count - 1]['end'];
        $lastTarget = $anchors === [] ? -INF : end($anchors)['right'];
        $closing = null;

        foreach ($gaps as $gap => [$quietFrom]) {
            if (! isset($used[$gap]) && $quietFrom > $lastTarget && abs($quietFrom - $lastEnd) <= self::REACH_END
                && ($closing === null || abs($quietFrom - $lastEnd) < abs($closing - $lastEnd))) {
                $closing = $quietFrom;
            }
        }

        if ($anchors === [] && $closing === null) {
            return $words;
        }

        $firstStart = (float) $words[0]['start'];

        if ($anchors === [] || $anchors[0]['from'] > $firstStart) {
            array_unshift($anchors, $this->pin($firstStart, $firstStart));
        }

        if ($closing !== null) {
            $anchors[] = $this->pin($lastEnd, $closing);
        } elseif ($lastEnd > end($anchors)['to'] && $lastEnd > end($anchors)['right']) {
            $anchors[] = $this->pin($lastEnd, $lastEnd);
        }

        $retimed = $words;

        foreach ($words as $index => $word) {
            $start = (float) $word['start'];
            $retimed[$index]['start'] = round(min($start, $this->warp($anchors, $start, 'right')), 3);
            $retimed[$index]['end'] = round($this->warp($anchors, (float) $word['end'], 'left'), 3);
        }

        foreach ($retimed as $index => $word) {
            if ($index > 0 && $word['start'] < $retimed[$index - 1]['start'] + self::MIN_WORD) {
                return $words;
            }

            $end = isset($retimed[$index + 1]) ? min($word['end'], $retimed[$index + 1]['start']) : $word['end'];
            $retimed[$index]['end'] = round(max($end, $word['start'] + self::MIN_WORD), 3);
        }

        return $retimed;
    }

    /**
     * Pair pauses with the word starts they most likely precede: a pause
     * ending a little before a word's transcribed start, or one the start
     * falls inside. The first word of a line may sit further from its
     * breath. Each pause and each word is used once, in order.
     *
     * @param  list<array{start: float, end: float, br?: bool}>  $words
     * @param  list<array{0: float, 1: float}>  $gaps
     * @param  array<int, bool>|null  $used  filled with the matched gap indexes
     * @return list<array{from: float, to: float, left: float, right: float}>
     */
    private function startAnchors(array $words, array $gaps, ?array &$used): array
    {
        $pairs = [];

        foreach ($gaps as $gap => [$quietFrom, $quietTo]) {
            foreach ($words as $index => $word) {
                $start = (float) $word['start'];
                $opensLine = $index === 0 || ! empty($words[$index - 1]['br']);
                $reach = $opensLine && $quietTo - $quietFrom >= self::BREATH ? self::REACH_LINE : self::REACH_WORD;
                $inside = $start >= $quietFrom && $start <= $quietTo;

                if ($inside || ($quietTo < $start && $start - $quietTo <= $reach)) {
                    $pairs[] = [$inside ? 0.0 : ($start - $quietTo) / $reach, $gap, $index];
                }
            }
        }

        usort($pairs, fn (array $a, array $b) => $a[0] <=> $b[0]);

        $gapOf = [];
        $used = [];

        foreach ($pairs as [, $gap, $index]) {
            if (! isset($gapOf[$index]) && ! isset($used[$gap])) {
                $gapOf[$index] = $gap;
                $used[$gap] = true;
            }
        }

        ksort($gapOf);
        $anchors = [];
        $lastGap = -1;
        $lastRight = -INF;
        $used = [];

        foreach ($gapOf as $index => $gap) {
            [$quietFrom, $quietTo] = $gaps[$gap];
            $start = (float) $words[$index]['start'];
            $right = min($start, $quietTo);

            if ($gap <= $lastGap || $quietFrom < $lastRight + self::MIN_WORD) {
                continue;
            }

            $previousEnd = $index > 0 ? min($start, (float) $words[$index - 1]['end']) : $start;
            $anchors[] = ['from' => $previousEnd, 'to' => $start, 'left' => min($quietFrom, $right), 'right' => $right];
            $lastGap = $gap;
            $lastRight = $right;
            $used[$gap] = true;
        }

        return $anchors;
    }

    /**
     * An anchor holding one transcript moment at a given time.
     *
     * @return array{from: float, to: float, left: float, right: float}
     */
    private function pin(float $at, float $time): array
    {
        return ['from' => $at, 'to' => $at, 'left' => $time, 'right' => $time];
    }

    /**
     * Where a transcript time lands once the anchors are applied. An anchor
     * maps the transcript's end of the word before a pause ("from") to where
     * the quiet begins ("left") and the start of the word after it ("to") to
     * where the voice returns ("right"). Between two anchors times are
     * stretched linearly; outside them they shift like the nearest anchor.
     * Mapping words that were already moved this way leaves them in place.
     *
     * @param  list<array{from: float, to: float, left: float, right: float}>  $anchors  in order
     */
    private function warp(array $anchors, float $time, string $side): float
    {
        $before = null;
        $after = null;

        foreach ($anchors as $anchor) {
            if ($time >= $anchor['from'] - 0.0005 && $time <= $anchor['to'] + 0.0005) {
                return $anchor[$side];
            }

            if ($anchor['to'] < $time) {
                $before = $anchor;
            } elseif ($after === null) {
                $after = $anchor;
            }
        }

        if ($before === null) {
            return $time + $after['left'] - $after['from'];
        }

        if ($after === null) {
            return $time + $before['right'] - $before['to'];
        }

        $ratio = ($time - $before['to']) / max(0.001, $after['from'] - $before['to']);

        return $before['right'] + $ratio * ($after['left'] - $before['right']);
    }

    /**
     * Loudness in dB of every frame of raw 16-bit mono audio, smoothed over
     * three frames so single clicks do not count as voice.
     *
     * @return list<float>
     */
    private function levels(string $pcm): array
    {
        $frameBytes = (int) round(self::FRAME * self::RATE) * 2;
        $raw = [];

        for ($offset = 0; $offset + $frameBytes <= strlen($pcm); $offset += $frameBytes) {
            $sum = 0.0;

            foreach (unpack('s*', substr($pcm, $offset, $frameBytes)) as $sample) {
                $sum += $sample * $sample;
            }

            $raw[] = 10 * log10($sum / ($frameBytes / 2) / 32768 ** 2 + 1e-12);
        }

        $levels = [];
        $last = count($raw) - 1;

        foreach ($raw as $index => $level) {
            $levels[] = ($raw[max(0, $index - 1)] + $level + $raw[min($last, $index + 1)]) / 3;
        }

        return $levels;
    }

    /**
     * Stretches at least MIN_GAP long whose loudness stays more than
     * clips.transcription.pause_drop dB under the voice level (the 80th
     * percentile), the same measure the transcriber uses for its pauses.
     *
     * @param  list<float>  $levels
     * @return list<array{0: float, 1: float}>
     */
    private function quietStretches(array $levels, float $from): array
    {
        if (count($levels) < 25) {
            return [];
        }

        $sorted = $levels;
        sort($sorted);
        $threshold = $sorted[(int) floor(count($sorted) * 0.8)] - (float) config('clips.transcription.pause_drop');

        $stretches = [];
        $open = null;

        foreach ($levels as $index => $level) {
            if ($level < $threshold) {
                $open ??= $index;

                continue;
            }

            if ($open !== null) {
                $stretches[] = [$open, $index];
                $open = null;
            }
        }

        if ($open !== null) {
            $stretches[] = [$open, count($levels)];
        }

        $merged = [];
        $blip = (int) round(self::BLIP / self::FRAME);

        foreach ($stretches as $stretch) {
            $last = array_key_last($merged);

            if ($last !== null && $blip >= $stretch[0] - $merged[$last][1]) {
                $merged[$last][1] = $stretch[1];
            } else {
                $merged[] = $stretch;
            }
        }

        $gaps = [];

        foreach ($merged as [$start, $end]) {
            if (($end - $start) * self::FRAME >= self::MIN_GAP) {
                $gaps[] = [round($from + $start * self::FRAME, 3), round($from + $end * self::FRAME, 3)];
            }
        }

        return $gaps;
    }
}
