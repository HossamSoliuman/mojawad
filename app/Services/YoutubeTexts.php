<?php

namespace App\Services;

use App\Models\Qari;
use App\Models\Tilawa;
use App\Support\QuranCorpus;
use App\Support\TilawaTitle;

/**
 * What a recitation says about itself on YouTube, worded the way people search
 * there: the surah, the reciter by full and short name, and "mujawwad". The
 * English version is shown to viewers whose YouTube is not in Arabic.
 */
class YoutubeTexts
{
    private const TITLE_LIMIT = 100;

    /** YouTube counts all tags together, with the commas and quotes around them. */
    private const TAGS_LIMIT = 500;

    /** Surahs of one recitation that get their own facts and tags. */
    private const MAX_SURAHS = 3;

    /** Longest opening verse quoted. A longer one is left out, never cut. */
    private const OPENING_LIMIT = 300;

    public function title(Tilawa $tilawa, string $locale = 'ar'): string
    {
        $parts = array_values(array_filter([
            $this->name($tilawa, $locale),
            $this->sheikh($tilawa->qari, $locale),
            __('Mujawwad Quran', [], $locale),
            $locale === 'ar' ? $this->latinSurahs($tilawa) : null,
        ]));

        while (count($parts) > 1 && mb_strlen(implode(' | ', $parts)) > self::TITLE_LIMIT) {
            array_pop($parts);
        }

        return implode(' | ', $parts);
    }

    public function description(Tilawa $tilawa, string $locale = 'ar'): string
    {
        $qari = $tilawa->qari;
        $sheikh = $this->sheikh($qari, $locale);
        $name = $this->name($tilawa, $locale);

        return implode("\n\n", array_filter([
            $sheikh === null
                ? __(':title, Mujawwad Quran recitation.', ['title' => $name], $locale)
                : __(':title in the voice of :sheikh, Mujawwad Quran recitation.', ['title' => $name, 'sheikh' => $sheikh], $locale),
            $tilawa->status === 'active'
                ? __('Listen to the recitation on Mojawad:', [], $locale)."\n".$this->link(route('tilawa.show', $tilawa))
                : null,
            $this->facts($tilawa, $locale),
            $this->opening($tilawa, $locale),
            trim((string) ($locale === 'en' ? $qari?->biography_en : $qari?->biography_ar)),
            $sheikh !== null && $qari->isActive()
                ? __('More recitations by :sheikh:', ['sheikh' => $sheikh], $locale)."\n".$this->link(route('qaris.show', $qari))
                : null,
            __('Subscribe to Mojawad for new recitations by the great reciters.', [], $locale),
            $this->hashtags($tilawa, $locale),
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
        $name = $tilawa->qari?->name_ar;
        $short = $this->shortName($tilawa->qari, 'ar');
        $english = $this->shortName($tilawa->qari, 'en');
        $isFull = TilawaTitle::isFull((string) $tilawa->title_ar);
        $tags = [];

        foreach ($this->surahs($tilawa) as $surah) {
            $arabic = 'سورة '.config('surahs.'.$surah);
            $latin = 'Surah '.config('surahs_en.'.$surah);

            array_push($tags, $arabic, $this->looseSpelling($arabic), $isFull ? $arabic.' كاملة' : null);

            if ($short !== null) {
                array_push($tags, "{$arabic} {$short}", "{$arabic} {$short} مجود");
            }

            array_push($tags, $latin, $english === null ? null : "{$latin} {$english}");
        }

        if ($short !== null) {
            array_push($tags, $name, $short, $this->looseSpelling($name), $this->looseSpelling($short), "{$short} مجود", "{$short} تجويد", "الشيخ {$short}");
        }

        array_push($tags, 'قرآن مجود', 'تلاوة مجودة', 'قران كريم', $english, $english === null ? null : "{$english} mujawwad", 'mujawwad quran');

        return $this->fitting($tags);
    }

    /**
     * @return array<string, array{title: string, description: string}>
     */
    public function localizations(Tilawa $tilawa): array
    {
        return ['en' => ['title' => $this->title($tilawa, 'en'), 'description' => $this->description($tilawa, 'en')]];
    }

    /**
     * The recitation's own title, or the same in English.
     */
    private function name(Tilawa $tilawa, string $locale): string
    {
        $arabic = trim((string) $tilawa->title_ar);

        if ($locale === 'ar') {
            return $arabic;
        }

        $surahs = $this->latinSurahs($tilawa);

        if ($surahs === null) {
            return trim((string) $tilawa->title_en) ?: $arabic;
        }

        if (TilawaTitle::isFull($arabic)) {
            return "{$surahs} (Full)";
        }

        $range = $this->range($tilawa);
        $part = TilawaTitle::partNumber($arabic);

        return match (true) {
            $range !== null => "{$surahs}, Verses {$range[0]}-{$range[1]}",
            $part !== null => "{$surahs} (Part {$part})",
            default => "From {$surahs}",
        };
    }

    private function latinSurahs(Tilawa $tilawa): ?string
    {
        $names = array_map(fn (int $surah): string => (string) config('surahs_en.'.$surah), $this->surahs($tilawa));

        return $names === [] ? null : 'Surah '.implode(' & ', $names);
    }

    /**
     * @return list<int>
     */
    private function surahs(Tilawa $tilawa): array
    {
        $numbers = array_filter(array_map('intval', $tilawa->surahs ?: [$tilawa->surah_number]));

        return array_slice(array_values(array_unique($numbers)), 0, self::MAX_SURAHS);
    }

    private function sheikh(?Qari $qari, string $locale): ?string
    {
        $name = $locale === 'en' ? ($qari?->name_en ?: $qari?->name_ar) : $qari?->name_ar;

        return blank($name) ? null : __('Sheikh :name', ['name' => $name], $locale);
    }

    /**
     * The name a reciter is searched by, which is often not the whole name.
     */
    private function shortName(?Qari $qari, string $locale): ?string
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

    private function facts(Tilawa $tilawa, string $locale): string
    {
        $lines = array_map(fn (int $surah): string => __('Surah :surah is number :number in the Quran. Number of its verses: :count.', [
            'surah' => config(($locale === 'en' ? 'surahs_en.' : 'surahs.').$surah),
            'number' => $surah,
            'count' => count(QuranCorpus::ayat($surah)),
        ], $locale), $this->surahs($tilawa));

        $range = $this->range($tilawa);

        if ($range !== null && ! TilawaTitle::isFull((string) $tilawa->title_ar)) {
            $lines[] = __('This recitation runs from verse :from to verse :to.', ['from' => $range[0], 'to' => $range[1]], $locale);
        }

        return implode("\n", $lines);
    }

    private function opening(Tilawa $tilawa, string $locale): ?string
    {
        $range = $this->range($tilawa);

        if ($range === null) {
            return null;
        }

        $verse = trim(str_replace('۞', '', QuranCorpus::range((int) $tilawa->surah_number, $range[0], $range[0])[0] ?? ''));

        return $verse === '' || mb_strlen($verse) > self::OPENING_LIMIT
            ? null
            : __('The recitation opens with:', [], $locale)."\n﴿{$verse}﴾";
    }

    private function hashtags(Tilawa $tilawa, string $locale): string
    {
        $surah = $this->surahs($tilawa)[0] ?? null;
        $short = $this->shortName($tilawa->qari, $locale);

        $words = $locale === 'en'
            ? [$surah === null ? null : 'Surah '.config('surahs_en.'.$surah), $short, 'Quran', 'Mujawwad']
            : [$surah === null ? null : 'سورة '.config('surahs.'.$surah), $short, 'قرآن كريم', 'تلاوة مجودة'];

        return implode(' ', array_map(
            fn (string $words): string => '#'.preg_replace('/[^\pL\pM\pN]+/u', $locale === 'en' ? '' : '_', $words),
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
     * @param  list<?string>  $tags
     * @return list<string>
     */
    private function fitting(array $tags): array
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
