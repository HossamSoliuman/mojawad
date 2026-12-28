<?php

namespace App\Support;

use App\Models\VideoClip;

/**
 * The audio of a short as cut from its recitation: the stretch from `in` to
 * `out` with the cut ranges taken out. Times are seconds in the recitation
 * ("source" time); the short itself runs on "output" time, from zero to its
 * length, with the kept stretches played back to back.
 */
final class ShortEdit
{
    /** Cuts shorter than this are dropped as slips of the mouse. */
    public const MIN_CUT = 0.05;

    /** The short fade at each join, so a cut never clicks. */
    private const JOIN_FADE = 0.012;

    /**
     * @param  list<array{0: float, 1: float}>  $cuts  sorted, merged, inside (in, out)
     */
    private function __construct(
        public readonly float $in,
        public readonly float $out,
        public readonly array $cuts,
    ) {}

    /**
     * Build an edit from loose input: bounds are clamped to the recitation,
     * cuts outside the stretch are clipped, tiny ones dropped and overlapping
     * ones merged.
     *
     * @param  iterable<mixed>  $cuts
     */
    public static function make(float $in, float $out, iterable $cuts = [], ?float $total = null): self
    {
        $in = max(0.0, $in);
        $out = max($in, $total !== null ? min($out, $total) : $out);

        $ranges = [];

        foreach ($cuts as $cut) {
            if (! is_array($cut) || count($cut) < 2) {
                continue;
            }

            $values = array_values($cut);
            $from = max($in, min((float) $values[0], (float) $values[1]));
            $to = min($out, max((float) $values[0], (float) $values[1]));

            if ($to - $from >= self::MIN_CUT) {
                $ranges[] = [$from, $to];
            }
        }

        usort($ranges, fn (array $a, array $b) => $a[0] <=> $b[0]);

        $merged = [];

        foreach ($ranges as $range) {
            $last = array_key_last($merged);

            if ($last !== null && $range[0] <= $merged[$last][1] + 0.02) {
                $merged[$last][1] = max($merged[$last][1], $range[1]);
            } else {
                $merged[] = $range;
            }
        }

        return new self(
            round($in, 3),
            round($out, 3),
            array_map(fn (array $range) => [round($range[0], 3), round($range[1], 3)], $merged),
        );
    }

    /**
     * The clip's edit, or the plain stretch it was cut from when it has none.
     */
    public static function forClip(VideoClip $clip): self
    {
        $edit = is_array($clip->edit) ? $clip->edit : [];

        if (isset($edit['in'], $edit['out'])) {
            return self::make((float) $edit['in'], (float) $edit['out'], (array) ($edit['cuts'] ?? []));
        }

        $start = (float) $clip->clip_start;

        return self::make($start, $start + (float) $clip->clip_duration);
    }

    /**
     * The stretches that are kept, in source time.
     *
     * @return list<array{0: float, 1: float}>
     */
    public function segments(): array
    {
        $segments = [];
        $cursor = $this->in;

        foreach ($this->cuts as [$from, $to]) {
            if ($from > $cursor) {
                $segments[] = [$cursor, $from];
            }

            $cursor = max($cursor, $to);
        }

        if ($this->out > $cursor) {
            $segments[] = [$cursor, $this->out];
        }

        return $segments;
    }

    /**
     * How long the short runs, in seconds.
     */
    public function length(): float
    {
        return round(array_sum(array_map(fn (array $segment) => $segment[1] - $segment[0], $this->segments())), 3);
    }

    /**
     * Where a moment of the recitation lands in the short, or null when it
     * was cut or lies outside the short.
     */
    public function toOutput(float $source): ?float
    {
        $offset = 0.0;

        foreach ($this->segments() as [$from, $to]) {
            if ($source >= $from && $source <= $to) {
                return round($offset + $source - $from, 3);
            }

            $offset += $to - $from;
        }

        return null;
    }

    /**
     * Where a stretch of the recitation plays in the short: from its first
     * kept moment to its last, or null when all of it was cut.
     *
     * @return array{0: float, 1: float}|null
     */
    public function outputSpan(float $from, float $to): ?array
    {
        $start = null;
        $end = null;
        $offset = 0.0;

        foreach ($this->segments() as [$segmentFrom, $segmentTo]) {
            $overlapFrom = max($from, $segmentFrom);
            $overlapTo = min($to, $segmentTo);

            if ($overlapTo > $overlapFrom) {
                $start ??= $offset + $overlapFrom - $segmentFrom;
                $end = $offset + $overlapTo - $segmentFrom;
            }

            $offset += $segmentTo - $segmentFrom;
        }

        return $start === null ? null : [round($start, 3), round($end, 3)];
    }

    /**
     * The moment of the recitation heard at a point of the short.
     */
    public function toSource(float $output): float
    {
        $offset = 0.0;
        $segments = $this->segments();

        foreach ($segments as [$from, $to]) {
            $length = $to - $from;

            if ($output < $offset + $length) {
                return round($from + max(0.0, $output - $offset), 3);
            }

            $offset += $length;
        }

        return $segments === [] ? $this->in : end($segments)[1];
    }

    /**
     * An ffmpeg filter graph that plays the kept stretches back to back from
     * an input already seeked to `in`, each join softened by a tiny fade,
     * then fades the whole short in and out. The result is labelled [$label].
     *
     * loudnorm after concat stamps its first three seconds wrongly, which
     * leaves a hole in the sound once a platform re-encodes the file, so the
     * samples are timed again by counting them.
     */
    public function audioGraph(string $input = '0:a', string $label = 'aud', float $fadeIn = 0.3, float $fadeOut = 1.5, bool $loudnorm = true): string
    {
        $segments = $this->segments();
        $count = count($segments);

        if ($count === 0) {
            return "anullsrc=r=44100:cl=stereo,atrim=duration=0.1[{$label}]";
        }

        $parts = [];
        $parts[] = "[{$input}]asplit={$count}".implode('', array_map(fn (int $index) => "[src{$index}]", range(0, $count - 1)));

        foreach ($segments as $index => [$from, $to]) {
            $start = round($from - $this->in, 3);
            $end = round($to - $this->in, 3);
            $length = $end - $start;
            $chain = "[src{$index}]atrim=start={$start}:end={$end},asetpts=PTS-STARTPTS";

            if ($index > 0) {
                $chain .= ',afade=t=in:d='.self::JOIN_FADE;
            }

            if ($index < $count - 1) {
                $chain .= ',afade=t=out:st='.round(max(0, $length - self::JOIN_FADE), 3).':d='.self::JOIN_FADE;
            }

            $parts[] = $chain."[seg{$index}]";
        }

        $joined = implode('', array_map(fn (int $index) => "[seg{$index}]", range(0, $count - 1)))."concat=n={$count}:v=0:a=1";
        $length = $this->length();
        $tail = [];

        if ($loudnorm) {
            $tail[] = 'loudnorm';
            $tail[] = 'aresample=44100';
            $tail[] = 'asetpts=N/SR/TB';
        }

        if ($fadeIn > 0) {
            $tail[] = 'afade=t=in:d='.min($fadeIn, $length / 4);
        }

        if ($fadeOut > 0) {
            $fade = min($fadeOut, $length / 4);
            $tail[] = 'afade=t=out:st='.round(max(0, $length - $fade), 3).':d='.round($fade, 3);
        }

        $parts[] = $joined.($tail === [] ? '' : ','.implode(',', $tail))."[{$label}]";

        return implode(';', $parts);
    }

    /**
     * A stable fingerprint of the cut, for caching what was made from it.
     */
    public function key(): string
    {
        return sha1(json_encode($this->toArray()));
    }

    /**
     * @return array{in: float, out: float, cuts: list<array{0: float, 1: float}>}
     */
    public function toArray(): array
    {
        return ['in' => $this->in, 'out' => $this->out, 'cuts' => $this->cuts];
    }
}
