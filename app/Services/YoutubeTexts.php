<?php

namespace App\Services;

use App\Models\Qari;
use App\Models\Tilawa;
use App\Support\QuranCorpus;
use App\Support\TilawaTitle;

/**
 * What a recitation says about itself on YouTube, worded the way people search
 * there: the surah, the reciter by full and short name, and "mujawwad". Always
 * in Arabic, whatever the language of the viewer or the site. Only the tags
 * carry the English spellings too.
 */
class YoutubeTexts
{
    private const LOCALE = 'ar';

    private const TITLE_LIMIT = 100;

    /** YouTube counts all tags together, with the commas and quotes around them. */
    private const TAGS_LIMIT = 500;

    /** Surahs of one recitation that get their own facts and tags. */
    private const MAX_SURAHS = 3;

    /** Longest opening verse quoted. A longer one is left out, never cut. */
    private const OPENING_LIMIT = 300;

    public function title(Tilawa $tilawa): string
    {
        $parts = array_values(array_filter([
            trim((string) $tilawa->title_ar),
            $this->sheikh($tilawa->qari),
            __('Mujawwad Quran', [], self::LOCALE),
        ]));

        while (count($parts) > 1 && mb_strlen(implode(' | ', $parts)) > self::TITLE_LIMIT) {
            array_pop($parts);
        }

        return implode(' | ', $parts);
    }

    public function description(Tilawa $tilawa): string
    {
        $qari = $tilawa->qari;
        $sheikh = $this->sheikh($qari);
        $name = trim((string) $tilawa->title_ar);

        return implode("\n\n", array_filter([
            $sheikh === null
                ? __(':title, Mujawwad Quran recitation.', ['title' => $name], self::LOCALE)
                : __(':title in the voice of :sheikh, Mujawwad Quran recitation.', ['title' => $name, 'sheikh' => $sheikh], self::LOCALE),
            $tilawa->status === 'active'
                ? __('Listen to the recitation on Mojawad:', [], self::LOCALE)."\n".$this->link(route('tilawa.show', $tilawa))
                : null,
            $this->facts($tilawa),
            $this->opening($tilawa),
            trim((string) $qari?->biography_ar),
            $sheikh !== null && $qari->isActive()
                ? __('More recitations by :sheikh:', ['sheikh' => $sheikh], self::LOCALE)."\n".$this->link(route('qaris.show', $qari))
                : null,
            __('Subscribe to Mojawad for new recitations by the great reciters.', [], self::LOCALE),
            $this->hashtags($this->surahs($tilawa)[0] ?? null, $tilawa->qari),
        ]));
    }

    /**
     * The searches a recitation answers, most telling first, with the common
     * spellings of the names.
     *
     * @return list<string>
     */
    public function tags(Tilawa $tilawa): array
    {
        $isFull = TilawaTitle::isFull((string) $tilawa->title_ar);

        return $this->fitting([
            ...array_merge(...array_map(fn (int $surah): array => $this->surahTags($surah, $tilawa->qari, $isFull), $this->surahs($tilawa))),
            ...$this->reciterTags($tilawa->qari),
        ]);
    }

    /**
     * @return list<?string>
     */
    public function surahTags(int $surah, ?Qari $qari, bool $isFull = false): array
    {
        $short = $this->shortName($qari, 'ar');
        $english = $this->shortName($qari, 'en');
        $arabic = 'سورة '.config('surahs.'.$surah);
        $latin = 'Surah '.config('surahs_en.'.$surah);

        return [
            $arabic,
            $this->looseSpelling($arabic),
            $isFull ? $arabic.' كاملة' : null,
            $short === null ? null : "{$arabic} {$short}",
            $short === null ? null : "{$arabic} {$short} مجود",
            $latin,
            $english === null ? null : "{$latin} {$english}",
        ];
    }

    /**
     * @return list<?string>
     */
    public function reciterTags(?Qari $qari): array
    {
        $name = $qari?->name_ar;
        $short = $this->shortName($qari, 'ar');
        $english = $this->shortName($qari, 'en');

        return [
            ...($short === null ? [] : [$name, $short, $this->looseSpelling($name), $this->looseSpelling($short), "{$short} مجود", "{$short} تجويد", "الشيخ {$short}"]),
            'قرآن مجود',
            'تلاوة مجودة',
            'قران كريم',
            $english,
            $english === null ? null : "{$english} mujawwad",
            'mujawwad quran',
        ];
    }

    /**
     * @return list<int>
     */
    private function surahs(Tilawa $tilawa): array
    {
        $numbers = array_filter(array_map('intval', $tilawa->surahs ?: [$tilawa->surah_number]));

        return array_slice(array_values(array_unique($numbers)), 0, self::MAX_SURAHS);
    }

    public function sheikh(?Qari $qari): ?string
    {
        return blank($qari?->name_ar) ? null : __('Sheikh :name', ['name' => $qari->name_ar], self::LOCALE);
    }

    /**
     * The name a reciter is searched by, which is often not the whole name.
     */
    public function shortName(?Qari $qari, string $locale): ?string
    {
        if ($qari === null) {
            return null;
        }

        return config("publishing.youtube.reciters.{$qari->slug}.{$locale}")
            ?? ($locale === 'en' ? $qari->name_en : $qari->name_ar);
    }

    /**
     * The verses recited, when they are known for sure.
     *
     * @return array{0: int, 1: int}|null
     */
    private function range(Tilawa $tilawa): ?array
    {
        if ($tilawa->isMultiSurah() || ! $tilawa->surah_number) {
            return null;
        }

        if (TilawaTitle::isFull((string) $tilawa->title_ar)) {
            return [1, count(QuranCorpus::ayat((int) $tilawa->surah_number))];
        }

        return $tilawa->ayah_from && $tilawa->ayah_to && $tilawa->ayah_confidence !== 'low'
            ? [$tilawa->ayah_from, $tilawa->ayah_to]
            : null;
    }

    private function facts(Tilawa $tilawa): string
    {
        $lines = array_map(fn (int $surah): string => __('Surah :surah is number :number in the Quran. Number of its verses: :count.', [
            'surah' => config('surahs.'.$surah),
            'number' => $surah,
            'count' => count(QuranCorpus::ayat($surah)),
        ], self::LOCALE), $this->surahs($tilawa));

        $range = $this->range($tilawa);

        if ($range !== null && ! TilawaTitle::isFull((string) $tilawa->title_ar)) {
            $lines[] = __('This recitation runs from verse :from to verse :to.', ['from' => $range[0], 'to' => $range[1]], self::LOCALE);
        }

        return implode("\n", $lines);
    }

    private function opening(Tilawa $tilawa): ?string
    {
        $range = $this->range($tilawa);

        if ($range === null) {
            return null;
        }

        $verse = trim(str_replace('۞', '', QuranCorpus::range((int) $tilawa->surah_number, $range[0], $range[0])[0] ?? ''));

        return $verse === '' || mb_strlen($verse) > self::OPENING_LIMIT
            ? null
            : __('The recitation opens with:', [], self::LOCALE)."\n﴿{$verse}﴾";
    }

    /**
     * @param  list<string>  $more
     */
    public function hashtags(?int $surah, ?Qari $qari, array $more = []): string
    {
        $words = [
            $surah === null ? null : 'سورة '.config('surahs.'.$surah),
            $this->shortName($qari, 'ar'),
            'قرآن كريم',
            'تلاوة مجودة',
            ...$more,
        ];

        return implode(' ', array_map(
            fn (string $words): string => '#'.preg_replace('/[^\pL\pM\pN]+/u', '_', $words),
            array_filter($words),
        ));
    }

    /**
     * How many people type a name: no hamza, "ى" for a final "ي" and "عبد"
     * joined to the next word.
     */
    private function looseSpelling(string $text): string
    {
        $text = str_replace(['أ', 'إ', 'آ'], 'ا', $text);
        $text = (string) preg_replace('/ي(?=\s|$)/u', 'ى', $text);

        return str_replace('عبد ال', 'عبدال', $text);
    }

    /**
     * As many of the tags as YouTube takes, each one once.
     *
     * @param  list<?string>  $tags
     * @return list<string>
     */
    public function fitting(array $tags): array
    {
        $kept = [];
        $length = 0;

        foreach (array_unique(array_filter($tags)) as $tag) {
            $cost = mb_strlen($tag) + (str_contains($tag, ' ') ? 2 : 0) + 1;

            if ($length + $cost <= self::TAGS_LIMIT) {
                $kept[] = $tag;
                $length += $cost;
            }
        }

        return $kept;
    }

    private function link(string $url): string
    {
        return $url.'?'.http_build_query((array) config('publishing.youtube.utm'));
    }
}
