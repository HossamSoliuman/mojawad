<?php

namespace App\Support;

use App\Models\Collection as RecitationCollection;
use App\Models\Qari;
use App\Models\Tilawa;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Names the pages of the public site from their paths.
 */
class PageTitles
{
    /**
     * @param  iterable<string>  $paths
     * @return array<string, string> keyed by path
     */
    public static function for(iterable $paths): array
    {
        $paths = collect($paths)->unique()->values();

        $tilawat = self::named($paths, '/tilawa/', fn (Collection $slugs) => Tilawa::query()->with('qari')->whereIn('slug', $slugs)->get()
            ->mapWithKeys(fn (Tilawa $tilawa): array => [$tilawa->slug => $tilawa->title.($tilawa->qari ? ' - '.$tilawa->qari->name : '')]));
        $qaris = self::named($paths, '/qaris/', fn (Collection $slugs) => Qari::query()->whereIn('slug', $slugs)->get()->pluck('name', 'slug'));
        $collections = self::named($paths, '/collections/', fn (Collection $slugs) => RecitationCollection::query()->whereIn('slug', $slugs)->get()->pluck('title', 'slug'));

        return $paths->mapWithKeys(fn (string $path): array => [
            $path => $tilawat[$path] ?? $qaris[$path] ?? $collections[$path] ?? self::fixed($path) ?? rawurldecode($path),
        ])->all();
    }

    /**
     * @param  Collection<int, string>  $paths
     * @param  callable(Collection<int, string>): Collection<string, string>  $load
     * @return array<string, string>
     */
    private static function named(Collection $paths, string $prefix, callable $load): array
    {
        $slugs = $paths->filter(fn (string $path): bool => str_starts_with($path, $prefix))
            ->mapWithKeys(fn (string $path): array => [$path => rawurldecode(Str::after($path, $prefix))]);

        if ($slugs->isEmpty()) {
            return [];
        }

        $names = $load($slugs->values());

        return $slugs->map(fn (string $slug): ?string => $names[$slug] ?? null)->filter()->all();
    }

    private static function fixed(string $path): ?string
    {
        if (preg_match('~^/surah/(\d+)$~', $path, $match)) {
            return __('Surah :name', ['name' => config('surahs.'.$match[1], $match[1])]);
        }

        return match (rtrim($path, '/')) {
            '' => __('Home'),
            '/qaris' => __('Qaris'),
            '/collections' => __('Collections'),
            '/likes' => __('Likes'),
            '/saved' => __('Saved'),
            '/profile' => __('Profile'),
            '/login' => __('Login'),
            '/register' => __('Register'),
            '/privacy' => __('Privacy policy'),
            default => null,
        };
    }
}
