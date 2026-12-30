<?php

namespace App\Support;

/**
 * Checks everyday Arabic spelling against the mushaf's. People search with
 * "الأبواب", not with "ٱلۡأَبۡوَٰبَ", but the plain spelling is written by an AI,
 * so a word only counts when it is the same word letter for letter, give or
 * take what the mushaf is known to write its own way.
 */
final class PlainSpelling
{
    /** Words whose small alef is left out in everyday spelling too, such as "هذا" and "لكن". */
    private const UNWRITTEN_ALEF = '/هَٰذ|هَٰه|هَٰٓؤ|ذَٰل|لَٰك|لَٰه|حۡمَٰن|أُوْلَٰٓ|مَٰوَٰ/u';

    /** Vowels, doubling and other marks that never stand for a letter. */
    private const MARKS = '/[\x{064B}-\x{0651}\x{0656}-\x{065F}\x{06D6}-\x{06DB}\x{06DD}-\x{06E4}\x{06E9}-\x{06ED}]/u';

    private const HAMZA = '[ءأإؤئ]';

    /** @var array<string, string> */
    private static array $patterns = [];

    public static function matches(string $mushaf, string $plain): bool
    {
        self::$patterns[$mushaf] ??= self::pattern($mushaf);

        return preg_match(self::$patterns[$mushaf], $plain) === 1;
    }

    /**
     * The spellings a word of the mushaf may have today, as a pattern.
     */
    private static function pattern(string $word): string
    {
        $word = str_replace(["\u{0640}", '۞', '۩'], '', $word);
        $alef = preg_match(self::UNWRITTEN_ALEF, $word) === 1 ? 'ا?' : 'ا';

        // "ٱلَّيۡل" is written with both of its lams today, "ٱلَّذِي" is not.
        $word = (string) preg_replace('/ٱلَّ(?![ذت]ِ)/u', 'ٱلLّ', $word);
        // "رَحۡمَتَ" may end like "رحمة", "قَالَتۡ" may not.
        $word = (string) preg_replace('/ت(?=[\x{064B}-\x{0650}]*[\x{06D6}-\x{06DB}]*$)/u', 'T', $word);
        // "يَٰقَوۡمِ" and "هَٰٓأَنتُمۡ" are two words today.
        $word = (string) preg_replace('/^([وف]َ)?([يه]َ)\x{0670}(?!ذ|ه|ٓؤ)/u', '$1$2A', $word);
        // A small alef on "و" or "ى" takes its place, one after it stands by itself.
        $word = (string) preg_replace(['/و\x{0670}/u', '/ى\x{0670}(?=\x{0653}?[\x{06D6}-\x{06DB}]*$)/u', '/ى\x{0670}/u'], ['ا', 'ى', 'ا'], $word);
        $word = (string) preg_replace(['/اْ/u', '/أ[\x{064B}-\x{0650}]?\x{0653}/u', '/ص\x{06DC}/u'], ['O', 'آ', 'S'], $word);
        // The small "و" and "ي" that only lengthen a final "ه" are never written.
        $word = (string) preg_replace('/(?<=[ُِ])[\x{06E5}\x{06E6}](?=\x{0653}?[\x{06D6}-\x{06DB}]*$)(?<=ه.[\x{06E5}\x{06E6}])/u', '', $word);
        $word = (string) preg_replace([self::MARKS, '/[\x{0652}\x{0653}\x{06DC}]/u'], '', $word);
        // Every hamza the mushaf sets apart, alone or before the alef that lengthens it.
        $word = (string) preg_replace(['/\x{0670}[\x{0654}]|[ء\x{0654}\x{0655}][ا\x{0670}]/u', '/[\x{0654}\x{0655}]/u', '/ءو$/u'], ['M', 'ء', 'Hو'], $word);

        return '/^'.strtr($word, [
            'ٱ' => 'ا',
            'L' => 'ل?',
            'T' => '[تة]',
            'A' => 'ا ?',
            'O' => 'ا?',
            'S' => '[صس]',
            'M' => '(?:آ|'.self::HAMZA.'[اى]|أى)',
            'H' => self::HAMZA,
            'ء' => self::HAMZA,
            'ؤ' => self::HAMZA,
            'ئ' => self::HAMZA,
            "\u{0670}" => $alef,
            "\u{06E5}" => 'و?',
            "\u{06E6}" => 'ي?',
            "\u{06E7}" => 'ي',
            "\u{06E8}" => 'ن',
        ]).(str_ends_with($word, 'Hو') ? 'ا?' : '').'$/u';
    }
}
