<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Asks Cloudflare Turnstile whether a form was sent by a person. It stays out
 * of the way until both of its keys are set.
 */
class Turnstile
{
    public const FIELD = 'cf-turnstile-response';

    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    private const TIMEOUT = 8;

    private const MAX_TOKEN_LENGTH = 2048;

    public function enabled(): bool
    {
        return filled($this->siteKey()) && filled(config('services.turnstile.secret_key'));
    }

    public function siteKey(): ?string
    {
        return config('services.turnstile.site_key');
    }

    /**
     * No answer from Cloudflare counts as a failed check: the visitor can send
     * the form again, a bot must not get through.
     */
    public function passes(mixed $token): bool
    {
        if (! is_string($token) || $token === '' || strlen($token) > self::MAX_TOKEN_LENGTH) {
            return false;
        }

        try {
            return Http::asForm()->timeout(self::TIMEOUT)->post(self::VERIFY_URL, [
                'secret' => config('services.turnstile.secret_key'),
                'response' => $token,
            ])->json('success') === true;
        } catch (ConnectionException $exception) {
            report($exception);

            return false;
        }
    }
}
