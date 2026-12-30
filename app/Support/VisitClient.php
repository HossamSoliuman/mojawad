<?php

namespace App\Support;

/**
 * What a visitor browses with, read from the browser's user agent.
 */
class VisitClient
{
    private const BOTS = '~bot|crawl|spider|slurp|headless|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|preview|facebookexternalhit|facebookcatalog|embedly|curl|wget|python|scrapy|phantom|selenium|puppeteer|playwright|java/|go-http|axios|node-fetch~i';

    /** The first match wins, so the ones that also call themselves Chrome or Safari come first. */
    private const BROWSERS = [
        'Facebook' => '~FBAN|FBAV|FB_IAB~',
        'Instagram' => '~Instagram~',
        'TikTok' => '~musical_ly|BytedanceWebview|TikTok~i',
        'Samsung Internet' => '~SamsungBrowser~',
        'Edge' => '~Edg(e|A|iOS)?/~',
        'Opera' => '~OPR/|Opera|OPT/~',
        'Firefox' => '~Firefox|FxiOS~',
        'Chrome' => '~Chrome|CriOS~',
        'Safari' => '~Safari|iPhone|iPad~',
    ];

    private const SYSTEMS = [
        'iOS' => '~iPhone|iPad|iPod~',
        'Android' => '~Android~',
        'Windows' => '~Windows~',
        'macOS' => '~Macintosh~',
        'ChromeOS' => '~CrOS~',
        'Linux' => '~Linux~',
    ];

    public function __construct(private string $userAgent, private bool $touch = false) {}

    public function isBot(): bool
    {
        return $this->userAgent === '' || preg_match(self::BOTS, $this->userAgent) === 1;
    }

    public function device(): string
    {
        return match (true) {
            $this->isTouchMac(), preg_match('~iPad|Tablet|Android(?!.*Mobile)~i', $this->userAgent) === 1 => 'tablet',
            preg_match('~Mobi|iPhone|iPod|Android~i', $this->userAgent) === 1 => 'mobile',
            default => 'desktop',
        };
    }

    public function system(): ?string
    {
        return $this->isTouchMac() ? 'iOS' : $this->firstMatch(self::SYSTEMS);
    }

    public function browser(): ?string
    {
        return $this->firstMatch(self::BROWSERS);
    }

    /**
     * An iPad introduces itself as a Mac; only its touch screen gives it away.
     */
    private function isTouchMac(): bool
    {
        return $this->touch && str_contains($this->userAgent, 'Macintosh');
    }

    /**
     * @param  array<string, string>  $patterns
     */
    private function firstMatch(array $patterns): ?string
    {
        foreach ($patterns as $name => $pattern) {
            if (preg_match($pattern, $this->userAgent) === 1) {
                return $name;
            }
        }

        return null;
    }
}
