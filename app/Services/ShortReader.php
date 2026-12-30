<?php

namespace App\Services;

use App\Support\PlainSpelling;
use App\Support\QuranCorpus;
use App\Support\ShortPassage;
use App\Support\ShortReading;
use App\Support\ShortTheme;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Reads the ayat of a short once its words are known: what they are about, so
 * the short can stand on a photo that suits them, and which of its words name
 * it best, spelled the way people type them. Asked in text only, apart from
 * the transcription: that one must never be told which ayat it is hearing.
 */
class ShortReader
{
    /** How many ayat on each side are shown to the AI as context. */
    private const CONTEXT = 4;

    /** Fewest and most words of a title taken from the ayat. */
    private const TITLE_WORDS = [3, 10];

    /**
     * What could not be read is left empty: a short never fails over it.
     */
    public function read(ShortPassage $passage): ShortReading
    {
        if ($passage->isEmpty() || blank(config('publishing.transcription.gemini.api_key'))) {
            return new ShortReading;
        }

        return $this->ask($this->prompt($passage), $passage);
    }

    private function prompt(ShortPassage $passage): string
    {
        [$from, $to] = $passage->ayat();
        $themes = implode("\n", array_map(fn (ShortTheme $theme) => "- {$theme->value}: {$theme->meaning()}", ShortTheme::cases()));
        $surah = 'Surah '.config('surahs.'.$passage->surah)." ({$passage->surah}), ayat {$from}-{$to}";
        $context = implode("\n", QuranCorpus::range($passage->surah, max(1, $from - self::CONTEXT), $to + self::CONTEXT));
        $count = count($passage->words);
        $words = json_encode(array_combine(range(1, $count), $passage->texts()), JSON_UNESCAPED_UNICODE);
        [$fewest, $most] = self::TITLE_WORDS;

        return <<<PROMPT
A short video of a Quran recitation needs a background photo that suits what its ayat are about (their siyaq), and a title taken from its words.
{$surah}.

# The recited passage, word by word ({$count} words)
{$words}

# The ayat around it, to understand the context only
{$context}

# Themes
{$themes}

# What to return
"theme": the one theme of the recited passage as a whole. When it moves between themes, choose the one it dwells on most. When it tells a story, choose "stories", unless the passage itself is mostly a supplication or a threat. Choose "general" only when no other theme fits.
"plain": the {$count} words under the same numbers, each in everyday Arabic spelling (imla'i) with its hamzas and without any diacritics or Quranic marks, such as "الأبواب" for "ٱلۡأَبۡوَٰبَ", "الصلاة" for "ٱلصَّلَوٰةَ" and "يا أيها" for "يَـٰٓأَيُّهَا". Never add, drop, join or change a word.
"title": {$fewest} to {$most} words that follow each other in "plain", copied exactly: the part people know this passage by and would search for. It must be a complete sentence that starts and ends where a reader may, and that is true to the ayah when read alone. It ends on a word with a pause mark (ۖ ۗ ۚ), on the last word of an ayah or where the sentence is complete: "وهو الله لا إله إلا هو" is right, "وهو الله لا إله إلا هو له الحمد" is not. Never cut off a condition, an exception or a negation, and never choose words spoken by disbelievers or wrongdoers without the words that say who speaks. When in doubt, take the opening words of the passage up to a good stop.
Return ONLY JSON: {"theme": "<key>", "plain": {"1": "<word>", ...}, "title": "<words>"}
PROMPT;
    }

    /**
     * Models are tried in turn until the theme and the spelling of every word
     * are known, keeping what each of them got right.
     */
    private function ask(string $prompt, ShortPassage $passage): ShortReading
    {
        $gemini = config('publishing.transcription.gemini');
        $words = $passage->texts();
        $lastError = 'no model available';
        $theme = null;
        $plain = [];
        $titles = [];

        foreach ((array) config('clips.themes.models') as $model) {
            $model = trim($model);

            if ($model === '' || Cache::has(RecitationTranscriber::EXHAUSTED_KEY.$model)) {
                continue;
            }

            try {
                $response = Http::timeout((int) config('clips.themes.timeout'))
                    ->withHeaders(['x-goog-api-key' => (string) $gemini['api_key']])
                    ->post(rtrim((string) $gemini['base_url'], '/').'/models/'.$model.':generateContent', [
                        'contents' => [['parts' => [['text' => $prompt]]]],
                        'generationConfig' => ['temperature' => 0, 'responseMimeType' => 'application/json'],
                    ]);
            } catch (ConnectionException $exception) {
                $lastError = "{$model}: ".$exception->getMessage();

                continue;
            }

            if ($response->status() === 429) {
                Cache::put(RecitationTranscriber::EXHAUSTED_KEY.$model, true, now()->addHours(2));
            }

            if (! $response->successful()) {
                $lastError = "{$model}: HTTP {$response->status()}";

                continue;
            }

            $answer = $this->parse((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''));
            $theme ??= is_string($answer['theme'] ?? null) ? ShortTheme::tryFrom(strtolower(trim($answer['theme']))) : null;
            $plain += $this->spelled($words, $answer['plain'] ?? null);
            $titles[] = $answer['title'] ?? null;
            $isSpelled = array_diff($words, array_keys($plain)) === [];

            if ($theme !== null && $isSpelled) {
                return new ShortReading($theme, $plain, $this->title($passage, $plain, $titles));
            }

            $lastError = $theme === null ? "{$model} named no known theme" : "{$model} changed the words";
        }

        Log::warning('The ayat of a short could not be fully read: '.$lastError);

        return array_diff($words, array_keys($plain)) === []
            ? new ShortReading($theme, $plain, $this->title($passage, $plain, $titles))
            : new ShortReading($theme);
    }

    /**
     * The everyday spelling of each word that is still the word asked about.
     *
     * @param  list<string>  $words
     * @return array<string, string>
     */
    private function spelled(array $words, mixed $plain): array
    {
        $spelled = [];

        foreach ($words as $index => $word) {
            $answer = is_array($plain) ? ($plain[$index + 1] ?? null) : null;

            if (is_string($answer) && PlainSpelling::matches($word, trim($answer))) {
                $spelled[$word] = trim($answer);
            }
        }

        return $spelled;
    }

    /**
     * The first title that is really taken from the passage. One that runs on
     * past a stop without reaching the next is taken back to that stop.
     *
     * @param  array<string, string>  $plain
     * @param  list<mixed>  $titles
     */
    private function title(ShortPassage $passage, array $plain, array $titles): ?string
    {
        [$fewest, $most] = self::TITLE_WORDS;

        foreach (array_filter($titles, is_string(...)) as $title) {
            $title = trim($title);

            foreach ($passage->stretches() as $stretch) {
                foreach (array_keys($stretch) as $from) {
                    $chosen = [];
                    $stop = 0;

                    foreach (array_slice($stretch, $from, $most + 2) as $index => $word) {
                        $chosen[] = $plain[$word['text']];
                        $stop = $word['stop'] ? $index + 1 : $stop;

                        if (implode(' ', $chosen) === $title) {
                            $kept = $stop >= $fewest ? $stop : count($chosen);

                            if ($kept >= $fewest) {
                                return implode(' ', array_slice($chosen, 0, $kept));
                            }
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function parse(string $text): array
    {
        $text = trim((string) preg_replace('/^```(?:json)?|```$/m', '', trim($text)));
        $answer = json_decode($text, true);

        return is_array($answer) ? $answer : [];
    }
}
