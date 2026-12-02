<?php

namespace App\Services;

use App\Support\ShortLook;

class ShortSubtitleWriter
{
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
     * @param  list<array{text: string, start: float, end: float}>  $line
     * @return list<string>
     */
    private function wordEvents(array $line, float $lineEnd, string $mode, string $highlight, string $position): array
    {
        $events = [];
        $count = count($line);
        $texts = array_map(fn (array $word) => $this->ayahNumbers($this->clean($word['text'])), $line);

        foreach ($line as $k => $word) {
            $start = $word['start'];
            $end = $k < $count - 1 ? $line[$k + 1]['start'] : min($lineEnd, max($word['end'], $start + 0.3));

            if ($end - $start < 0.02) {
                continue;
            }

            if ($mode === 'single') {
                $events[] = $this->event('Ayah', $start, $k < $count - 1 ? $end : $lineEnd,
                    '{'.$position.'\1c'.$highlight.'\fscx88\fscy88\t(0,140,\fscx100\fscy100)\fad(90,'.($k < $count - 1 ? 0 : 160).')}'.$texts[$k]);

                continue;
            }

            $parts = [];

            foreach ($texts as $i => $text) {
                $parts[] = match (true) {
                    $i < $k => '{\r}'.$text,
                    $i === $k => '{\r\1c'.$highlight.($mode === 'reveal' ? '\alpha&HFF&\t(0,140,\alpha&H00&)' : '').'}'.$text,
                    default => '{\r\alpha'.($mode === 'reveal' ? '&HFF&' : '&H70&').'}'.$text,
                };
            }

            $events[] = $this->event('Ayah', $start, $end, '{'.$position.($k === 0 ? '\fad(160,0)' : '').'}'.implode(' ', $parts));
        }

        $tailStart = end($line)['end'] > $line[$count - 1]['start'] + 0.3 ? end($line)['end'] : $line[$count - 1]['start'] + 0.3;

        if ($mode !== 'single' && $lineEnd - $tailStart >= 0.05) {
            $events[] = $this->event('Ayah', $tailStart, $lineEnd, '{'.$position.'\fad(0,200)}'.implode(' ', $texts));
        }

        return $events;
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
