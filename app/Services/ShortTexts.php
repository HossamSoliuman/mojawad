<?php

namespace App\Services;

use App\Models\VideoClip;
use App\Support\QuranCorpus;
use App\Support\ShortPassage;

/**
 * What a short says about itself on every channel, worded after the ayat heard
 * in it and the reciter, never after the recitation it was cut from: people
 * look for a short by its words. Always in Arabic.
 */
class ShortTexts
{
    private const LOCALE = 'ar';

    private const TITLE_LIMIT = 100;

    /** Longest run of words from the ayat that opens a title. */
    private const PHRASE_LIMIT = 60;

    /** Longest ayat quoted in full. Longer ones are left out, never cut. */
    private const AYAT_LIMIT = 900;

    /** Words a phrase cut short must not hang on. */
    private const HANGING = ['من', 'في', 'على', 'عن', 'إلى', 'أن', 'إن', 'ما', 'لا', 'إلا', 'ثم', 'أو', 'أم', 'لم', 'لن', 'قد', 'هو', 'هي', 'الذي', 'التي', 'الذين', 'وما', 'ولا', 'ومن', 'وفي', 'وعلى', 'وإن', 'وأن', 'قال', 'وقال', 'إذا', 'إذ', 'كل', 'بل', 'يا', 'غير', 'بين'];

    public function __construct(private YoutubeTexts $youtube) {}

    /**
     * What the short is called in the admin: its words and the surah.
     */
    public function name(VideoClip $clip): ?string
    {
        $passage = ShortPassage::forClip($clip);

        return $passage->isEmpty()
            ? (trim((string) $clip->caption_ar) ?: $clip->tilawa?->title_ar)
            : $this->phrase($clip, $passage).' | '.$this->surah($passage);
    }

    /**
     * Its words, the reciter and the surah, as far as they fit.
     */
    public function title(VideoClip $clip): string
    {
        $passage = ShortPassage::forClip($clip);
        $qari = $clip->tilawa?->qari;
        $sheikh = $this->youtube->sheikh($qari);

        if ($passage->isEmpty()) {
            return trim((string) $clip->caption_ar) ?: implode(' | ', array_filter([$clip->tilawa?->title_ar, $sheikh]));
        }

        $phrase = $this->phrase($clip, $passage);
        $surah = $this->surah($passage);
        $short = $this->youtube->shortName($qari, 'ar');

        foreach ([
            [$phrase, $sheikh, $surah, __('Mujawwad Quran', [], self::LOCALE)],
            [$phrase, $sheikh, $surah],
            [$phrase, $short, $surah],
            [$phrase, $short],
        ] as $parts) {
            $title = implode(' | ', array_filter($parts));

            if (mb_strlen($title) <= self::TITLE_LIMIT) {
                return $title;
            }
        }

        return $phrase;
    }

    /**
     * @param  string  $invite  the line that leads to the whole recitation
     */
    public function description(VideoClip $clip, string $invite): string
    {
        $passage = ShortPassage::forClip($clip);
        $qari = $clip->tilawa?->qari;

        if ($passage->isEmpty()) {
            return implode("\n\n", [$this->title($clip), $invite, $this->hashtags($clip, ['shorts'])]);
        }

        [$from, $to] = $passage->ayat();
        $where = __($from === $to ? 'Surah :surah, verse :from,' : 'Surah :surah, verses :from to :to,', [
            'surah' => config('surahs.'.$passage->surah),
            'from' => $from,
            'to' => $to,
        ], self::LOCALE);
        $sheikh = $this->youtube->sheikh($qari);

        return implode("\n\n", array_filter([
            $this->spoken($clip, $passage)."\n".($sheikh === null
                ? __(':where Mujawwad Quran recitation.', ['where' => $where], self::LOCALE)
                : __(':where in the voice of :sheikh, Mujawwad Quran recitation.', ['where' => $where, 'sheikh' => $sheikh], self::LOCALE)),
            $this->ayat($passage),
            $invite,
            $this->hashtags($clip, ['shorts']),
        ]));
    }

    /**
     * The searches a short answers: its own words first, then its surah and
     * its reciter.
     *
     * @return list<string>
     */
    public function tags(VideoClip $clip): array
    {
        $passage = ShortPassage::forClip($clip);
        $qari = $clip->tilawa?->qari;
        $short = $this->youtube->shortName($qari, 'ar');

        if ($passage->isEmpty()) {
            return $clip->tilawa === null ? [] : $this->youtube->tags($clip->tilawa);
        }

        $phrase = $this->isSpelled($clip, $passage) ? rtrim($this->phrase($clip, $passage), '.') : null;

        return $this->youtube->fitting([
            $phrase,
            $phrase === null || $short === null ? null : "{$phrase} {$short}",
            ...$this->youtube->surahTags($passage->surah, $qari),
            ...$this->youtube->reciterTags($qari),
        ]);
    }

    /**
     * @param  list<string>  $more
     */
    public function hashtags(VideoClip $clip, array $more = []): string
    {
        return $this->youtube->hashtags(ShortPassage::forClip($clip)->surah, $clip->tilawa?->qari, $more);
    }

    private function surah(ShortPassage $passage): string
    {
        return __('Surah :name', ['name' => config('surahs.'.$passage->surah)], self::LOCALE);
    }

    /**
     * The words that name the short: those the AI chose while they are all
     * still heard in it, or else the ones it opens with.
     */
    private function phrase(VideoClip $clip, ShortPassage $passage): string
    {
        $isSpelled = $this->isSpelled($clip, $passage);
        $chosen = $isSpelled ? trim((string) ($clip->subtitles['title'] ?? '')) : '';
        $stretches = $this->spelled($clip, $passage);

        foreach ($chosen === '' ? [] : $stretches as $stretch) {
            if (str_contains(' '.implode(' ', array_column($stretch, 'text')).' ', " {$chosen} ")) {
                return $chosen;
            }
        }

        return $this->opening($stretches[0]);
    }

    /**
     * The first words up to the last good stop that fits, or as many as fit,
     * marked as going on.
     *
     * @param  list<array{text: string, stop: bool}>  $words
     */
    private function opening(array $words): string
    {
        $texts = array_column($words, 'text');
        $fits = 0;
        $stop = 0;

        foreach ($words as $index => $word) {
            if ($index > 0 && mb_strlen(implode(' ', array_slice($texts, 0, $index + 1))) > self::PHRASE_LIMIT) {
                break;
            }

            $fits = $index + 1;
            $stop = $word['stop'] && $fits > 1 ? $fits : $stop;
        }

        if ($fits === count($words) || $stop > 0) {
            return implode(' ', array_slice($texts, 0, $fits === count($words) ? $fits : $stop));
        }

        // A clause that opens with "and" is left out whole rather than halfway.
        for ($cut = $fits - 1; $cut >= max(3, intdiv($fits, 2)); $cut--) {
            if (str_starts_with($texts[$cut], 'و')) {
                $fits = $cut;

                break;
            }
        }

        while ($fits > 2 && in_array($texts[$fits - 1], self::HANGING, true)) {
            $fits--;
        }

        return implode(' ', array_slice($texts, 0, $fits)).'...';
    }

    /**
     * All the words heard, with a break where the short leaves some out.
     */
    private function spoken(VideoClip $clip, ShortPassage $passage): string
    {
        return implode(' ... ', array_map(
            fn (array $stretch): string => implode(' ', array_column($stretch, 'text')),
            $this->spelled($clip, $passage),
        ));
    }

    /**
     * The ayat the words are from, in full, as the mushaf has them.
     */
    private function ayat(ShortPassage $passage): ?string
    {
        $ayat = [];

        foreach (array_unique(array_column($passage->words, 'ayah')) as $ayah) {
            $text = trim(str_replace(['۞', '۩'], '', QuranCorpus::range($passage->surah, $ayah, $ayah)[0] ?? ''));
            $ayat[] = "﴿{$text}﴾";
        }

        $quote = implode("\n", $ayat);

        return mb_strlen($quote) > self::AYAT_LIMIT ? null : $quote;
    }

    /**
     * Whether every word has its everyday spelling. The two spellings are
     * never mixed.
     */
    private function isSpelled(VideoClip $clip, ShortPassage $passage): bool
    {
        return array_diff($passage->texts(), array_keys((array) ($clip->subtitles['plain'] ?? []))) === [];
    }

    /**
     * The stretches in everyday spelling, or in that of the mushaf without its
     * pause marks while the other is not known.
     *
     * @return list<list<array{text: string, stop: bool}>>
     */
    private function spelled(VideoClip $clip, ShortPassage $passage): array
    {
        $plain = $this->isSpelled($clip, $passage) ? (array) $clip->subtitles['plain'] : [];

        return array_map(fn (array $stretch): array => array_map(fn (array $word): array => [
            'text' => $plain[$word['text']] ?? (string) preg_replace('/[\x{06D6}-\x{06DC}]/u', '', $word['text']),
            'stop' => $word['stop'],
        ], $stretch), $passage->stretches());
    }
}
