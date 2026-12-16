<?php

namespace App\Services;

use App\Support\ShortLook;

class ShortSubtitleWriter
{
    public const LINE_FADE_IN = 0.35;

    public const LINE_FADE_OUT = 0.35;

    public const SINGLE_FADE_IN = 0.16;

    public const SINGLE_FADE_OUT = 0.1;

    /**
     * Build the ASS script burned into an auto short: the qari and surah at
     * the top, the brand at the bottom, and the recited ayat as timed cues in
     * the middle. libass shapes the Arabic; the fonts ship in resources/fonts.
     *
     * @param  list<array{start: float, end: float, text: string}>  $cues
     */
    public function ass(array $cues, string $qari, string $surah, float $duration, string $brand = 'mojawad.com'): string
    {
        $lines = [
            '[Script Info]',
            'ScriptType: v4.00+',
            'PlayResX: '.(int) config('clips.width'),
            'PlayResY: '.(int) config('clips.height'),
            'WrapStyle: 0',
            'ScaledBorderAndShadow: yes',
            '',
            '[V4+ Styles]',
            'Format: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding',
            'Style: Ayah,Amiri Quran,158,&H00FFFFFF,&H00FFFFFF,&H28000000,&H80000000,0,0,0,0,100,100,0,0,1,5,3,5,80,80,0,1',
            'Style: Qari,Aref Ruqaa,92,&H004FC9E8,&H004FC9E8,&H40000000,&H80000000,1,0,0,0,100,100,0,0,1,4,2,8,70,70,200,1',
            'Style: Surah,Tajawal Medium,58,&H00F0F0F0,&H00F0F0F0,&H40000000,&H80000000,0,0,0,0,100,100,0,0,1,3,2,8,70,70,345,1',
            'Style: Brand,Tajawal,40,&H30FFFFFF,&H30FFFFFF,&H64000000,&H8C000000,1,0,0,0,100,100,0,0,1,1,2,2,70,70,160,1',
            '',
            '[Events]',
            'Format: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text',
            $this->event('Qari', 0, $duration, '{\fad(400,0)\blur3}'.$this->clean($qari)),
            $this->event('Surah', 0, $duration, '{\fad(400,0)\blur3}'.$this->clean($surah)),
            $this->event('Brand', 0, $duration, $this->clean($brand)),
        ];

        foreach ($cues as $cue) {
            $lines[] = $this->event('Ayah', $cue['start'], $cue['end'], '{\fad(220,180)\blur4}'.$this->clean($cue['text']));
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * Build the ASS script of a short with word by word subtitles. Each line
     * is drawn whole on every event so it never shifts; the word being
     * recited is coloured, and in "reveal" the words still to come are kept
     * invisible, in "karaoke" they show dimmed. "single" shows one word at a
     * time. Base direction is detected per line (encoding -1) so the colour
     * changes inside a line keep the right-to-left word order.
     *
     * @param  list<list<array{text: string, start: float, end: float}>>  $lines  in short time
     * @param  array{texts: array{qari: string, surah: string, brand: string}, show: array{qari: bool, surah: bool, brand: bool}, subtitle: array{mode: string, size: int, y: float, color: string, per_line: int}}  $look
     */
    public function wordsAss(array $lines, array $look, float $duration): string
    {
        $mode = $look['subtitle']['mode'];
        $size = (int) round(ShortLook::AYAH_SIZE * $look['subtitle']['size'] / 100 * ($mode === 'single' ? 1.45 : 1));
        $highlight = ShortLook::assColor($look['subtitle']['color']);
        $position = '\an5\pos('.((int) config('clips.width') / 2).','.(int) round($look['subtitle']['y'] * (int) config('clips.height')).')';

        $script = [
            '[Script Info]',
            'ScriptType: v4.00+',
            'PlayResX: '.(int) config('clips.width'),
            'PlayResY: '.(int) config('clips.height'),
            'WrapStyle: 0',
            'ScaledBorderAndShadow: yes',
            '',
            '[V4+ Styles]',
            'Format: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding',
            "Style: Ayah,Amiri Quran,{$size},&H00FFFFFF,&H00FFFFFF,&H28000000,&H80000000,0,0,0,0,100,100,0,0,1,5,3,5,90,90,0,-1",
            'Style: Qari,Aref Ruqaa,92,&H004FC9E8,&H004FC9E8,&H40000000,&H80000000,1,0,0,0,100,100,0,0,1,4,2,8,70,70,200,-1',
            'Style: Surah,Tajawal Medium,58,&H00F0F0F0,&H00F0F0F0,&H40000000,&H80000000,0,0,0,0,100,100,0,0,1,3,2,8,70,70,345,-1',
            'Style: Brand,Tajawal,40,&H30FFFFFF,&H30FFFFFF,&H64000000,&H8C000000,1,0,0,0,100,100,0,0,1,1,2,2,70,70,160,1',
            '',
            '[Events]',
            'Format: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text',
        ];

        foreach (['qari' => 'Qari', 'surah' => 'Surah', 'brand' => 'Brand'] as $key => $style) {
            $text = $this->clean($look['texts'][$key] ?? '');

            if (($look['show'][$key] ?? false) && $text !== '') {
                $script[] = $this->event($style, 0, $duration, ($key === 'brand' ? '' : '{\fad(400,0)\blur3}').$text);
            }
        }

        foreach ($lines as $index => $line) {
            $next = $lines[$index + 1][0]['start'] ?? null;
            $hold = $mode === 'single' ? 1.2 : 6.0;
            $lineEnd = min($duration, end($line)['end'] + $hold, $next !== null ? $next - 0.04 : $duration);

            foreach ($this->wordEvents($line, $lineEnd, $mode, $highlight, $position) as $event) {
                $script[] = $event;
            }
        }

        return implode("\n", $script)."\n";
    }

    /**
     * A line eases in and out as a whole, across all of its word events, so
     * it never pops on or off. In "single" each word has its own shorter
     * envelope. The editor preview uses the same timings.
     *
     * @param  list<array{text: string, start: float, end: float}>  $line
     * @return list<string>
     */
    private function wordEvents(array $line, float $lineEnd, string $mode, string $highlight, string $position): array
    {
        $events = [];
        $count = count($line);
        $texts = array_map(fn (array $word) => $this->ayahNumbers($this->clean($word['text'])), $line);
        $lineEnvelope = $this->envelope($line[0]['start'], $lineEnd, self::LINE_FADE_IN, self::LINE_FADE_OUT);
        $white = '\1c&HFFFFFF&';

        foreach ($line as $k => $word) {
            $start = $word['start'];
            $end = $k < $count - 1 ? $line[$k + 1]['start'] : min($lineEnd, max($word['end'], $start + 0.3));

            if ($end - $start < 0.02) {
                continue;
            }

            if ($mode === 'single') {
                $wordEnd = $k < $count - 1 ? $end : $lineEnd;
                $envelope = $this->envelope($start, $wordEnd, self::SINGLE_FADE_IN, $k < $count - 1 ? self::SINGLE_FADE_OUT : self::LINE_FADE_OUT);

                $events[] = $this->event('Ayah', $start, $wordEnd,
                    '{'.$position.$this->fadeTag($start, $wordEnd, $envelope).'\1c'.$highlight.'\fscx92\fscy92\t(0,300,0.6,\fscx100\fscy100)}'.$texts[$k]);

                continue;
            }

            $parts = [];

            foreach ($texts as $i => $text) {
                $parts[] = match (true) {
                    $i < $k - 1 => '{\r}'.$text,
                    $i === $k - 1 => '{\r\1c'.$highlight.'\t(0,300,0.6,'.$white.')}'.$text,
                    $i === $k => $mode === 'reveal'
                        ? '{\r\1c'.$highlight.'\alpha&HFF&\t(0,380,0.6,\alpha&H00&)}'.$text
                        : '{\r\alpha&H70&\t(0,280,0.6,\alpha&H00&\1c'.$highlight.')}'.$text,
                    default => '{\r\alpha'.($mode === 'reveal' ? '&HFF&' : '&H70&').'}'.$text,
                };
            }

            $events[] = $this->event('Ayah', $start, $end, '{'.$position.$this->fadeTag($start, $end, $lineEnvelope).'}'.implode(' ', $parts));
        }

        $tailStart = end($line)['end'] > $line[$count - 1]['start'] + 0.3 ? end($line)['end'] : $line[$count - 1]['start'] + 0.3;

        if ($mode !== 'single' && $lineEnd - $tailStart >= 0.05) {
            $parts = $texts;
            $parts[$count - 1] = '{\1c'.$highlight.'\t(0,300,0.6,'.$white.')}'.$texts[$count - 1];

            $events[] = $this->event('Ayah', $tailStart, $lineEnd, '{'.$position.$this->fadeTag($tailStart, $lineEnd, $lineEnvelope).'}'.implode(' ', $parts));
        }

        return $events;
    }

    /**
     * Fade-in and fade-out lengths for a span, each kept under 40% of it so
     * short lines and words still reach full opacity.
     *
     * @return array{from: float, to: float, in: float, out: float}
     */
    private function envelope(float $from, float $to, float $in, float $out): array
    {
        $length = max(0.001, $to - $from);

        return ['from' => $from, 'to' => $to, 'in' => min($in, $length * 0.4), 'out' => min($out, $length * 0.4)];
    }

    /**
     * The \fade tag that draws an event's slice of an envelope, picking up
     * mid-fade when the event starts inside the fade-in or fade-out.
     *
     * @param  array{from: float, to: float, in: float, out: float}  $envelope
     */
    private function fadeTag(float $start, float $end, array $envelope): string
    {
        $inEnd = $envelope['from'] + $envelope['in'];
        $outStart = $envelope['to'] - $envelope['out'];

        if ($start >= $inEnd && $end <= $outStart) {
            return '';
        }

        $alpha = fn (float $time): int => (int) round(255 * (1 - max(0.0, min(1.0,
            ($time - $envelope['from']) / max(0.001, $envelope['in']),
            ($envelope['to'] - $time) / max(0.001, $envelope['out']),
        ))));
        $ms = fn (float $time): int => max(0, (int) round(($time - $start) * 1000));

        $a1 = $alpha($start);
        $fadingIn = $start < $inEnd;
        $t2 = $fadingIn ? $ms($inEnd) : 0;
        $a2 = $fadingIn || $start < $outStart ? 0 : $a1;
        $t3 = max($t2, $ms($outStart));
        $t4 = max($t3, $ms($envelope['to']));

        return '\fade('.$a1.','.$a2.',255,0,'.$t2.','.$t3.','.$t4.')';
    }

    private function event(string $style, float $start, float $end, string $text): string
    {
        return 'Dialogue: 0,'.$this->time($start).','.$this->time($end).','.$style.',,0,0,0,,'.$text;
    }

    /**
     * ASS timestamps are H:MM:SS.cc.
     */
    private function time(float $seconds): string
    {
        $centis = (int) round(max(0, $seconds) * 100);

        return sprintf('%d:%02d:%02d.%02d', intdiv($centis, 360000), intdiv($centis, 6000) % 60, intdiv($centis, 100) % 60, $centis % 100);
    }

    /**
     * libass draws the end-of-ayah sign with its number beside it rather
     * than inside, so word subtitles close an ayah with ornate brackets.
     */
    private function ayahNumbers(string $text): string
    {
        return (string) preg_replace('/\x{06DD}\s*([\x{0660}-\x{0669}]+)/u', '﴿$1﴾', $text);
    }

    /**
     * Strip characters that ASS would read as override tags or line breaks.
     */
    private function clean(string $text): string
    {
        return trim(str_replace(['{', '}', '\\', "\r", "\n"], ['', '', '', ' ', ' '], $text));
    }
}
