<?php

namespace App\Support;

/**
 * What the AI made of the ayat of a short. Anything it could not tell is left
 * empty, and the short does without it.
 */
final class ShortReading
{
    /**
     * @param  array<string, string>  $plain  everyday spelling by mushaf word
     * @param  string|null  $title  the words of the passage that name it best, in everyday spelling
     */
    public function __construct(
        public readonly ?ShortTheme $theme = null,
        public readonly array $plain = [],
        public readonly ?string $title = null,
    ) {}

    /**
     * As kept with the subtitles of a short.
     *
     * @return array{theme: ?string, plain: array<string, string>, title: ?string}
     */
    public function toArray(): array
    {
        return ['theme' => $this->theme?->value, 'plain' => $this->plain, 'title' => $this->title];
    }
}
