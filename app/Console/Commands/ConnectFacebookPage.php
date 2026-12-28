<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Swaps the page token for one issued by another Meta app. The token is typed
 * into a hidden prompt, never passed as an argument or printed, so it stays
 * out of the shell history and the logs. Nothing is saved unless Facebook
 * confirms that the new page token is permanent and may post.
 */
class ConnectFacebookPage extends Command
{
    protected $signature = 'facebook:connect {app : The id of the Meta app that posts to the page}';

    protected $description = 'Get a permanent page token from a user token and save it as FACEBOOK_PAGE_TOKEN';

    private const REQUIRED_SCOPES = ['pages_manage_posts', 'pages_read_engagement'];

    /** A user token living shorter than this gives a page token that expires too. */
    private const LONG_LIVED_AFTER_DAYS = 2;

    public function handle(): int
    {
        if (blank(config('publishing.facebook.page_id'))) {
            $this->components->error('FACEBOOK_PAGE_ID is not set.');

            return Command::FAILURE;
        }

        try {
            return $this->connect((string) $this->argument('app'));
        } catch (ConnectionException) {
            $this->components->error('Facebook could not be reached. Nothing was changed.');

            return Command::FAILURE;
        }
    }

    private function connect(string $appId): int
    {
        $userToken = trim((string) $this->secret('Paste the access token from the Graph API Explorer (it stays hidden)'));

        if ($userToken === '') {
            return $this->refuse('No token was entered.');
        }

        $problem = $this->tokenProblem($userToken, $appId);

        if ($problem !== null) {
            return $this->refuse($problem);
        }

        if (! $this->isLongLived($userToken)) {
            $secret = trim((string) $this->secret('Paste the app secret (App settings, Basic, Show)'));
            $exchange = $this->graph()->asForm()->post('oauth/access_token', [
                'grant_type' => 'fb_exchange_token',
                'client_id' => $appId,
                'client_secret' => $secret,
                'fb_exchange_token' => $userToken,
            ]);

            if (blank($exchange->json('access_token'))) {
                return $this->refuse('The token could not be made permanent: '.$this->readError($exchange));
            }

            $userToken = (string) $exchange->json('access_token');
        }

        $page = $this->graph($userToken)->get((string) config('publishing.facebook.page_id'), ['fields' => 'name,access_token']);
        $pageToken = (string) $page->json('access_token');

        if ($pageToken === '') {
            return $this->refuse('Facebook gave no token for the page: '.$this->readError($page));
        }

        $problem = $this->tokenProblem($pageToken, $appId);

        if ($problem !== null) {
            return $this->refuse($problem);
        }

        if ((int) $this->inspect($pageToken)->json('data.expires_at') !== 0) {
            return $this->refuse('The page token would expire.');
        }

        if (! $this->save($pageToken)) {
            return $this->refuse('The .env file could not be written.');
        }

        $this->components->info("Connected to {$page->json('name')}. The token does not expire.");

        if ($this->laravel->configurationIsCached()) {
            $this->components->warn('Run config:cache and queue:restart to start using it.');
        }

        return Command::SUCCESS;
    }

    private function tokenProblem(string $token, string $appId): ?string
    {
        $details = $this->inspect($token);

        if ($details->failed() || $details->json('data.is_valid') !== true) {
            return 'Facebook rejected the token: '.$this->readError($details);
        }

        if ((string) $details->json('data.app_id') !== $appId) {
            return "The token belongs to the app {$details->json('data.application')}, not to {$appId}. Choose the right app in the Explorer.";
        }

        $missing = array_diff(self::REQUIRED_SCOPES, (array) $details->json('data.scopes', []));

        return $missing === [] ? null : 'The token misses the permission(s) '.implode(', ', $missing).'.';
    }

    private function isLongLived(string $token): bool
    {
        $expiresAt = (int) $this->inspect($token)->json('data.expires_at');

        return $expiresAt === 0 || $expiresAt > now()->addDays(self::LONG_LIVED_AFTER_DAYS)->getTimestamp();
    }

    private function inspect(string $token): Response
    {
        return $this->graph($token)->get('debug_token', ['input_token' => $token]);
    }

    private function graph(?string $token = null): PendingRequest
    {
        $request = Http::timeout(30)->baseUrl('https://graph.facebook.com/'.config('publishing.facebook.graph_version'));

        return $token === null ? $request : $request->withToken($token);
    }

    private function save(string $token): bool
    {
        $path = $this->laravel->environmentFilePath();
        $contents = is_writable($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            return false;
        }

        $line = 'FACEBOOK_PAGE_TOKEN='.$token;
        $updated = preg_replace('/^FACEBOOK_PAGE_TOKEN=[^\r\n]*/m', $line, $contents, 1, $replaced);

        if ($replaced === 0) {
            $updated = rtrim($contents).PHP_EOL.$line.PHP_EOL;
        }

        return file_put_contents($path, $updated, LOCK_EX) !== false;
    }

    private function refuse(string $reason): int
    {
        $this->components->error($reason.' Nothing was changed.');

        return Command::FAILURE;
    }

    private function readError(Response $response): string
    {
        return (string) ($response->json('error.message') ?? $response->json('data.error.message') ?? 'HTTP '.$response->status());
    }
}
