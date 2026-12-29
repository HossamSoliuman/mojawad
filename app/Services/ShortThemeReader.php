<?php

namespace App\Services;

use App\Support\QuranCorpus;
use App\Support\ShortTheme;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Reads what the ayat of a short are about, once its words are known, so the
 * short can stand on a photo that suits them. Asked in text only, apart from
 * the transcription: that one must never be told which ayat it is hearing.
 */
class ShortThemeReader
{
    /** How many ayat on each side are shown to the AI as context. */
    private const CONTEXT = 4;

    /**
     * The theme of the recited words, or null when it could not be read. A
     * short never fails over its theme.
     *
     * @param  list<array{text: string, ayah?: int}>  $words
     */
    public function read(?int $surah, array $words): ?ShortTheme
    {
        $passage = trim(implode(' ', array_column($words, 'text')));

        if ($passage === '' || blank(config('publishing.transcription.gemini.api_key'))) {
            return null;
        }

        return $this->ask($this->prompt($surah, $passage, array_filter(array_map(fn (array $word) => (int) ($word['ayah'] ?? 0), $words))));
    }

    /**
     * @param  array<int, int>  $ayat
     */
    private function prompt(?int $surah, string $passage, array $ayat): string
    {
        $themes = implode("\n", array_map(fn (ShortTheme $theme) => "- {$theme->value}: {$theme->meaning()}", ShortTheme::cases()));
        $source = '';
        $context = '';

        if ($surah !== null && $ayat !== []) {
            $from = min($ayat);
            $to = max($ayat);
            $source = 'Surah '.config('surahs.'.$surah)." ({$surah}), ayat {$from}-{$to}.\n";
            $around = QuranCorpus::range($surah, max(1, $from - self::CONTEXT), $to + self::CONTEXT);
            $context = $around === [] ? '' : "\n# The ayat around it, to understand the context only\n".implode("\n", $around)."\n";
        }

        return <<<PROMPT
A short video of a Quran recitation needs a background photo that suits what its ayat are about (their siyaq).
{$source}
# The recited passage
{$passage}
{$context}
# Themes
{$themes}

Choose the one theme of the recited passage as a whole. When it moves between themes, choose the one it dwells on most. When it tells a story, choose "stories", unless the passage itself is mostly a supplication or a threat. Choose "general" only when no other theme fits.
Return ONLY JSON: {"theme": "<key>"}
PROMPT;
    }

    private function ask(string $prompt): ?ShortTheme
    {
        $gemini = config('publishing.transcription.gemini');
        $lastError = 'no model available';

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

            $theme = $response->successful() ? $this->parse((string) data_get($response->json(), 'candidates.0.content.parts.0.text', '')) : null;

            if ($theme !== null) {
                return $theme;
            }

            $lastError = $response->successful() ? "{$model} named no known theme" : "{$model}: HTTP {$response->status()}";
        }

        Log::warning('The theme of a short could not be read: '.$lastError);

        return null;
    }

    private function parse(string $text): ?ShortTheme
    {
        $text = trim((string) preg_replace('/^```(?:json)?|```$/m', '', trim($text)));
        $theme = data_get(json_decode($text, true), 'theme');

        return is_string($theme) ? ShortTheme::tryFrom(strtolower(trim($theme))) : null;
    }
}
