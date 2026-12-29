<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Fetches the photo behind a Pinterest link: a pin's page, the short pin.it
 * link of the share button, or the address of the image itself. Only
 * Pinterest's own hosts are ever contacted, whatever link is given.
 */
class PinterestPhotos
{
    private const TIMEOUT = 15;

    private const IMAGE_HOST = 'i.pinimg.com';

    private const SHORT_HOST = 'pin.it';

    private const EXTENSIONS = ['jpg', 'png', 'webp'];

    private const TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    /**
     * The contents of the largest version of the photo that fits the limit,
     * or null when the link leads to no photo.
     */
    public function download(string $link, int $maxBytes): ?string
    {
        try {
            $photo = $this->photoUrl(trim($link));

            foreach ($photo === null ? [] : $this->versions($photo) as $url) {
                $response = $this->get($url);

                if ($response->successful() && $this->isPhoto($response->body(), $maxBytes)) {
                    return $response->body();
                }
            }
        } catch (ConnectionException) {
            return null;
        }

        return null;
    }

    private function photoUrl(string $link): ?string
    {
        $link = preg_match('~^https?://~i', $link) === 1 ? $link : 'https://'.$link;

        if ($this->host($link) === self::SHORT_HOST) {
            $link = $this->followShortLink($link);
        }

        $path = (string) parse_url($link, PHP_URL_PATH);

        if ($this->host($link) === self::IMAGE_HOST) {
            return 'https://'.self::IMAGE_HOST.$path;
        }

        if (! $this->isPinterest($link) || ! str_starts_with($path, '/pin/')) {
            return null;
        }

        return $this->fromWidget($path) ?? $this->fromPage($path);
    }

    /**
     * A pin.it link passes through a few redirects before it names the pin.
     */
    private function followShortLink(string $link): string
    {
        for ($hop = 0; $hop < 5; $hop++) {
            if ($this->host($link) !== self::SHORT_HOST && ! $this->isPinterest($link)) {
                break;
            }

            if (str_starts_with((string) parse_url($link, PHP_URL_PATH), '/pin/') && $this->isPinterest($link)) {
                break;
            }

            $next = $this->get($link)->header('Location');

            if ($next === '') {
                break;
            }

            $link = $next;
        }

        return $link;
    }

    /**
     * What Pinterest gives sites that embed a pin: small and quick to read.
     */
    private function fromWidget(string $path): ?string
    {
        if (preg_match('~^/pin/(?:[^/]*--)?(\d+)(?:/|$)~', $path, $match) !== 1) {
            return null;
        }

        $images = $this->get('https://widgets.pinterest.com/v3/pidgets/pins/info/', ['pin_ids' => $match[1]])->json('data.0.images');
        $url = is_array($images) ? (end($images)['url'] ?? null) : null;

        return $this->host((string) $url) === self::IMAGE_HOST ? $url : null;
    }

    private function fromPage(string $path): ?string
    {
        $page = $this->get('https://www.pinterest.com'.$path)->body();

        if (preg_match('~<meta\b(?=[^>]*\bproperty="og:image")[^>]*\bcontent="([^"]+)"~i', $page, $match) !== 1) {
            return null;
        }

        $url = html_entity_decode($match[1]);

        return $this->host($url) === self::IMAGE_HOST ? $url : null;
    }

    /**
     * The addresses to try for a photo, largest first. The original can be of
     * another type than the smaller copies.
     *
     * @return list<string>
     */
    private function versions(string $photo): array
    {
        if (preg_match('~/((?:[0-9a-f]{2}/){3}[0-9a-f]{32})\.\w+$~i', $photo, $match) !== 1) {
            return [$photo];
        }

        $base = 'https://'.self::IMAGE_HOST;

        return [
            ...array_map(fn (string $extension) => "{$base}/originals/{$match[1]}.{$extension}", self::EXTENSIONS),
            "{$base}/736x/{$match[1]}.jpg",
            $photo,
        ];
    }

    private function isPhoto(string $contents, int $maxBytes): bool
    {
        if ($contents === '' || strlen($contents) > $maxBytes) {
            return false;
        }

        $info = @getimagesizefromstring($contents);

        return $info !== false && in_array($info[2], self::TYPES, true);
    }

    private function isPinterest(string $url): bool
    {
        return preg_match('~^(?:[a-z0-9-]+\.)*pinterest\.(?:com|[a-z]{2}|com?\.[a-z]{2})$~', $this->host($url)) === 1;
    }

    private function host(string $url): string
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST));
    }

    /**
     * @param  array<string, string>  $query
     *
     * @throws ConnectionException
     */
    private function get(string $url, array $query = []): Response
    {
        return Http::timeout(self::TIMEOUT)->withoutRedirecting()->get($url, $query === [] ? null : $query);
    }
}
