<?php

namespace App\Support;

use App\Services\PrayerLocator;
use Locale;

/**
 * The country a visitor is in, as a two-letter code.
 */
class Country
{
    /**
     * Cloudflare names the country on every request it passes on. Without it
     * (locally, or for an address it does not know) the browser's timezone
     * stands in.
     */
    public static function resolve(?string $cloudflare, ?string $timezone): ?string
    {
        $code = strtoupper((string) $cloudflare);

        if (preg_match('/^[A-Z]{2}$/', $code) && $code !== 'XX') {
            return $code;
        }

        return $timezone ? (PrayerLocator::zoneLocation($timezone)['country_code'] ?? null) : null;
    }

    public static function name(?string $code): string
    {
        if ($code === null || $code === '') {
            return __('Unknown country');
        }

        if ($code === 'PS') {
            return __('Palestine');
        }

        return class_exists(Locale::class)
            ? (Locale::getDisplayRegion('-'.$code, app()->getLocale()) ?: $code)
            : $code;
    }

    public static function flag(?string $code): ?string
    {
        return $code ? 'https://cdn.jsdelivr.net/npm/flag-icons@7.5.0/flags/4x3/'.strtolower($code).'.svg' : null;
    }
}
