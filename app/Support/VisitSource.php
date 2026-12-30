<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Where a visit came from: a short key for the places we know, otherwise the
 * host of the page that linked here.
 */
class VisitSource
{
    public const DIRECT = 'direct';

    public const APP = 'app';

    private const PLACES = [
        'google' => '~(^|\.)google\.|googlequicksearchbox~',
        'bing' => '~(^|\.)bing\.com$~',
        'duckduckgo' => '~duckduckgo\.com$~',
        'yahoo' => '~(^|\.)yahoo\.~',
        'yandex' => '~(^|\.)yandex\.|^ya\.ru$~',
        'facebook' => '~(^|\.)(facebook\.com|fb\.com|fb\.me|messenger\.com)$|com\.facebook\.~',
        'instagram' => '~(^|\.)instagram\.com$|com\.instagram\.~',
        'youtube' => '~(^|\.)(youtube\.com|youtu\.be)$|com\.google\.android\.youtube~',
        'tiktok' => '~(^|\.)tiktok\.com$~',
        'x' => '~^(t\.co|x\.com|(.+\.)?twitter\.com)$~',
        'whatsapp' => '~(^|\.)(whatsapp\.com|wa\.me)$|com\.whatsapp~',
        'telegram' => '~(^|\.)(t\.me|telegram\.(org|me))$|org\.telegram\.~',
        'pinterest' => '~(^|\.)pinterest\.~',
        'chatgpt' => '~(^|\.)(chatgpt|openai)\.com$~',
    ];

    /**
     * @param  ?string  $tag  the link's own utm_source, which knows best
     * @param  ?string  $referrer  the host of the page before
     */
    public static function resolve(?string $tag, ?string $referrer): string
    {
        $tag = Str::lower(trim((string) $tag));
        $referrer = Str::after(Str::lower(trim((string) $referrer)), 'www.');

        if ($tag !== '') {
            return Str::limit(self::known($tag) ?? $tag, 80, '');
        }

        return $referrer === '' ? self::DIRECT : Str::limit(self::known($referrer) ?? $referrer, 80, '');
    }

    public static function label(string $source): string
    {
        return match ($source) {
            self::DIRECT => __('Direct'),
            self::APP => __('Home screen app'),
            'google' => 'Google',
            'bing' => 'Bing',
            'duckduckgo' => 'DuckDuckGo',
            'yahoo' => 'Yahoo',
            'yandex' => 'Yandex',
            'facebook' => __('Facebook'),
            'instagram' => __('Instagram'),
            'youtube' => __('YouTube'),
            'tiktok' => __('TikTok'),
            'x' => 'X',
            'whatsapp' => __('WhatsApp'),
            'telegram' => __('Telegram'),
            'pinterest' => __('Pinterest'),
            'chatgpt' => 'ChatGPT',
            default => $source,
        };
    }

    public static function icon(string $source): string
    {
        return match ($source) {
            self::DIRECT => 'fas fa-arrow-right-to-bracket flip-rtl',
            self::APP => 'fas fa-mobile-screen',
            'google' => 'fab fa-google',
            'yahoo' => 'fab fa-yahoo',
            'yandex' => 'fab fa-yandex',
            'bing', 'duckduckgo' => 'fas fa-magnifying-glass',
            'facebook' => 'fab fa-facebook',
            'instagram' => 'fab fa-instagram',
            'youtube' => 'fab fa-youtube',
            'tiktok' => 'fab fa-tiktok',
            'x' => 'fab fa-x-twitter',
            'whatsapp' => 'fab fa-whatsapp',
            'telegram' => 'fab fa-telegram',
            'pinterest' => 'fab fa-pinterest',
            default => 'fas fa-link',
        };
    }

    private static function known(string $place): ?string
    {
        if (isset(self::PLACES[$place]) || $place === self::APP) {
            return $place;
        }

        foreach (self::PLACES as $key => $pattern) {
            if (preg_match($pattern, $place) === 1) {
                return $key;
            }
        }

        return null;
    }
}
