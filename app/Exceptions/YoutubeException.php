<?php

namespace App\Exceptions;

use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * A refusal from YouTube or from Google's sign-in, with the reason they gave.
 */
class YoutubeException extends RuntimeException
{
    public static function rejected(Response $response): self
    {
        return new self(__('YouTube refused it: :error', ['error' => self::readError($response)]));
    }

    /**
     * API errors carry an object with a message (sometimes with links in it),
     * sign-in errors a code and a description.
     */
    public static function readError(Response $response): string
    {
        $error = $response->json('error');
        $message = is_array($error) ? ($error['message'] ?? null) : ($response->json('error_description') ?? $error);

        return filled($message)
            ? trim(html_entity_decode(strip_tags((string) $message)))
            : 'HTTP '.$response->status();
    }
}
