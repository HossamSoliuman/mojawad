<?php

namespace App\Services;

use App\Exceptions\YoutubeException;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * The link to the YouTube channel: the keys of our Google app and the
 * permission the channel gave it. Both are entered on the Channels page and
 * kept encrypted in the settings; the `.env` values only count until then.
 */
class YoutubeConnection
{
    private const SETTING = 'youtube.connection';

    /** Covers uploading, deleting and reading the channel's name. */
    private const SCOPE = 'https://www.googleapis.com/auth/youtube.force-ssl';

    private const AUTHORIZE_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    /** Seconds allowed for the calls that upload nothing. */
    private const TIMEOUT = 30;

    /** Seconds before its end that an access token is replaced. */
    private const RENEW_BEFORE = 300;

    private ?string $accessToken = null;

    private ?CarbonImmutable $accessTokenEndsAt = null;

    public function hasKeys(): bool
    {
        return filled($this->clientId()) && filled($this->clientSecret());
    }

    public function isConnected(): bool
    {
        return $this->hasKeys() && filled($this->refreshToken());
    }

    public function clientId(): ?string
    {
        return $this->stored('client_id') ?? config('publishing.youtube.client_id');
    }

    public function redirectUri(): string
    {
        return route('admin.channels.youtube.callback');
    }

    /**
     * The channel videos go out on, once connected from the Channels page.
     *
     * @return array{id: string, title: string, handle: ?string}|null
     */
    public function channel(): ?array
    {
        return $this->stored('channel');
    }

    /**
     * Save the keys of the Google app. A permission given to another app does
     * not work with them, so it is dropped when the app changes.
     */
    public function saveKeys(string $clientId, string $clientSecret): void
    {
        $sameApp = $clientId === $this->clientId();

        $this->store([
            'client_id' => $clientId,
            'client_secret' => Crypt::encryptString($clientSecret),
        ] + ($sameApp ? $this->all() : []));
    }

    /**
     * Where Google asks for the permission to post on the channel.
     */
    public function authorizeUrl(string $state): string
    {
        return self::AUTHORIZE_URL.'?'.http_build_query([
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'access_type' => 'offline',
            'prompt' => 'select_account consent',
            'state' => $state,
        ]);
    }

    /**
     * Turn the code Google sent back into a lasting permission, and keep it
     * only when it opens a channel.
     *
     * @return array{id: string, title: string, handle: ?string}
     */
    public function connect(string $code): array
    {
        $response = Http::asForm()->timeout(self::TIMEOUT)->post(self::TOKEN_URL, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => $this->clientId(),
            'client_secret' => $this->clientSecret(),
            'redirect_uri' => $this->redirectUri(),
        ]);

        if ($response->failed()) {
            throw YoutubeException::rejected($response);
        }

        $refreshToken = (string) $response->json('refresh_token');

        if ($refreshToken === '' || ! in_array(self::SCOPE, explode(' ', (string) $response->json('scope')), true)) {
            throw new YoutubeException(__('Google did not give the permission to post. Connect again and allow it.'));
        }

        $this->remember((string) $response->json('access_token'), (int) $response->json('expires_in'));

        $channel = $this->readChannel();

        $this->store(['refresh_token' => Crypt::encryptString($refreshToken), 'channel' => $channel] + $this->all());

        return $channel;
    }

    /**
     * Why the channel cannot be posted to right now, if it cannot.
     */
    public function problem(): ?string
    {
        try {
            $this->accessToken();
        } catch (YoutubeException $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    /**
     * A request signed for the channel.
     */
    public function request(int $timeout = self::TIMEOUT): PendingRequest
    {
        return Http::timeout($timeout)->withToken($this->accessToken())->withoutRedirecting();
    }

    private function accessToken(): string
    {
        if ($this->accessToken !== null && $this->accessTokenEndsAt?->isFuture()) {
            return $this->accessToken;
        }

        $response = Http::asForm()->timeout(self::TIMEOUT)->post(self::TOKEN_URL, [
            'grant_type' => 'refresh_token',
            'refresh_token' => $this->refreshToken(),
            'client_id' => $this->clientId(),
            'client_secret' => $this->clientSecret(),
        ]);

        if ($response->json('error') === 'invalid_grant') {
            throw new YoutubeException(__('The YouTube connection has ended. Connect again on the Channels page.'));
        }

        if ($response->failed()) {
            throw YoutubeException::rejected($response);
        }

        return $this->remember((string) $response->json('access_token'), (int) $response->json('expires_in'));
    }

    private function remember(string $token, int $seconds): string
    {
        $this->accessTokenEndsAt = CarbonImmutable::now()->addSeconds($seconds - self::RENEW_BEFORE);

        return $this->accessToken = $token;
    }

    /**
     * @return array{id: string, title: string, handle: ?string}
     */
    private function readChannel(): array
    {
        $response = $this->request()->get('https://www.googleapis.com/youtube/v3/channels', ['part' => 'snippet', 'mine' => 'true']);

        if ($response->failed()) {
            throw YoutubeException::rejected($response);
        }

        $id = (string) $response->json('items.0.id');

        if ($id === '') {
            throw new YoutubeException(__('This Google account has no YouTube channel.'));
        }

        return [
            'id' => $id,
            'title' => (string) $response->json('items.0.snippet.title'),
            'handle' => $response->json('items.0.snippet.customUrl'),
        ];
    }

    private function clientSecret(): ?string
    {
        return $this->decrypted('client_secret') ?? config('publishing.youtube.client_secret');
    }

    private function refreshToken(): ?string
    {
        return $this->decrypted('refresh_token') ?? config('publishing.youtube.refresh_token');
    }

    /**
     * A value encrypted with an application key that has since changed is lost,
     * and has to be entered again.
     */
    private function decrypted(string $key): ?string
    {
        $value = $this->stored($key);

        try {
            return $value === null ? null : Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }

    private function stored(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    private function all(): array
    {
        return (array) Setting::get(self::SETTING, []);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function store(array $values): void
    {
        Setting::set(self::SETTING, $values);
    }
}
