<?php

namespace App\Support;

use App\Models\Tilawa;

/**
 * How a short looks: its still background, how dark it is, the lines of text
 * on it and how the words of the recitation appear. Kept on the clip's edit
 * next to the audio cut, and shared by the editor preview and the render. The
 * background is "auto" until one is picked by hand: it then follows the theme
 * of the recited ayat.
 */
final class ShortLook
{
    public const MODES = ['reveal', 'karaoke', 'single'];

    public const COLORS = ['#E8C94F', '#FFFFFF', '#5EE0A1', '#F4ECD8'];

    /** libass sizes text by its full line height; these fonts' em is this share of it. */
    public const EM_RATIO = [
        'ayah' => 0.3605,
        'qari' => 0.6024,
        'surah' => 0.7189,
        'brand' => 0.6775,
    ];

    /** How long before the reciter starts a word it is lit, by default. */
    public const LEAD = 0.3;

    /** The most a word may be lit ahead of the reciter. */
    public const MAX_LEAD = 0.8;

    /** Subtitle size at 100%, in libass units. */
    public const AYAH_SIZE = 210;

    /**
     * @return array{background: ?string, background_auto: bool, focus: array{0: float, 1: float}, dim: float, texts: array{qari: string, surah: string, brand: string}, show: array{qari: bool, surah: bool, brand: bool}, subtitle: array{mode: string, size: int, y: float, color: string, per_line: int, lead: float}}
     */
    public static function defaults(?Tilawa $tilawa, ?string $background = null, ?int $surah = null): array
    {
        $surah ??= $tilawa?->surah_number;

        return [
            'background' => $background,
            'background_auto' => true,
            'focus' => [0.5, 0.5],
            'dim' => 0.46,
            'texts' => [
                'qari' => $tilawa?->qari?->name_ar ? __('Sheikh :name', ['name' => $tilawa->qari->name_ar], 'ar') : '',
                'surah' => $surah ? __('Surah :name', ['name' => config('surahs.'.$surah)], 'ar') : '',
                'brand' => 'mojawad.com',
            ],
            'show' => ['qari' => true, 'surah' => true, 'brand' => true],
            'subtitle' => [
                'mode' => 'reveal',
                'size' => 100,
                'y' => 0.52,
                'color' => self::COLORS[0],
                'per_line' => 5,
                'lead' => self::LEAD,
            ],
        ];
    }

    /**
     * The look stored on an edit, completed from the defaults and kept
     * within bounds.
     *
     * @param  array<string, mixed>  $edit
     * @return array{background: ?string, background_auto: bool, focus: array{0: float, 1: float}, dim: float, texts: array{qari: string, surah: string, brand: string}, show: array{qari: bool, surah: bool, brand: bool}, subtitle: array{mode: string, size: int, y: float, color: string, per_line: int, lead: float}}
     */
    public static function from(array $edit, ?Tilawa $tilawa, ?int $surah = null): array
    {
        $look = self::defaults($tilawa, null, $surah);

        $look['background'] = isset($edit['background']) && is_string($edit['background']) ? $edit['background'] : null;
        $look['background_auto'] = (bool) ($edit['background_auto'] ?? false);

        $focus = array_values((array) ($edit['focus'] ?? []));
        $look['focus'] = [self::clamp($focus[0] ?? 0.5, 0, 1), self::clamp($focus[1] ?? 0.5, 0, 1)];
        $look['dim'] = self::clamp($edit['dim'] ?? $look['dim'], 0, 0.85);

        foreach (['qari', 'surah', 'brand'] as $line) {
            if (isset($edit['texts'][$line]) && is_string($edit['texts'][$line])) {
                $look['texts'][$line] = mb_substr(trim($edit['texts'][$line]), 0, 80);
            }

            if (isset($edit['show'][$line])) {
                $look['show'][$line] = (bool) $edit['show'][$line];
            }
        }

        $subtitle = (array) ($edit['subtitle'] ?? []);

        if (in_array($subtitle['mode'] ?? null, self::MODES, true)) {
            $look['subtitle']['mode'] = $subtitle['mode'];
        }

        if (is_string($subtitle['color'] ?? null) && preg_match('/^#[0-9A-Fa-f]{6}$/', $subtitle['color'])) {
            $look['subtitle']['color'] = strtoupper($subtitle['color']);
        }

        $look['subtitle']['size'] = (int) self::clamp($subtitle['size'] ?? 100, 60, 160);
        $look['subtitle']['y'] = self::clamp($subtitle['y'] ?? $look['subtitle']['y'], 0.25, 0.85);
        $look['subtitle']['per_line'] = (int) self::clamp($subtitle['per_line'] ?? 5, 1, 10);
        $look['subtitle']['lead'] = self::clamp($subtitle['lead'] ?? self::LEAD, 0, self::MAX_LEAD);

        return $look;
    }

    /**
     * A "#RRGGBB" colour as an ASS "&HBBGGRR&" colour.
     */
    public static function assColor(string $hex): string
    {
        $hex = ltrim($hex, '#');

        return '&H'.strtoupper(substr($hex, 4, 2).substr($hex, 2, 2).substr($hex, 0, 2)).'&';
    }

    private static function clamp(mixed $value, float $min, float $max): float
    {
        return round(max($min, min($max, is_numeric($value) ? (float) $value : $min)), 3);
    }
}
