<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\YoutubeException;
use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Services\YoutubeAutoPoster;
use App\Services\YoutubeConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The trip to Google and back that lets the app post on the YouTube channel.
 */
class YoutubeController extends Controller
{
    private const STATE = 'youtube.connect-state';

    public function __construct(private YoutubeConnection $connection) {}

    public function connect(Request $request): RedirectResponse
    {
        if (! $this->connection->hasKeys()) {
            return $this->back('error', __('Save the client ID and the client secret first.'));
        }

        $state = Str::random(40);
        $request->session()->put(self::STATE, $state);

        return redirect()->away($this->connection->authorizeUrl($state));
    }

    public function callback(Request $request, YoutubeAutoPoster $poster): RedirectResponse
    {
        $state = (string) $request->session()->pull(self::STATE);

        if ($state === '' || ! hash_equals($state, (string) $request->query('state'))) {
            return $this->back('error', __('That sign-in is no longer valid. Connect again.'));
        }

        if (blank($request->query('code'))) {
            return $this->back('error', __('YouTube was not connected.'));
        }

        try {
            $channel = $this->connection->connect((string) $request->query('code'));
        } catch (YoutubeException $exception) {
            return $this->back('error', $exception->getMessage());
        } catch (ConnectionException) {
            return $this->back('error', __(':channel could not be reached.', ['channel' => __('YouTube')]));
        }

        $poster->checkConnection();
        $this->fillChannel($channel);

        return $this->back('success', __('Connected to :channel.', ['channel' => $channel['title']]));
    }

    /**
     * Fill in the channel's own handle and link where none was written yet.
     *
     * @param  array{id: string, title: string, handle: ?string}  $details
     */
    private function fillChannel(array $details): void
    {
        $channel = Channel::query()->where('key', 'youtube')->first();

        $channel?->update([
            'handle' => $channel->handle ?? $details['handle'],
            'url' => $channel->url ?? 'https://www.youtube.com/channel/'.$details['id'],
        ]);
    }

    private function back(string $tone, string $message): RedirectResponse
    {
        return redirect()->route('admin.channels')->with($tone, $message);
    }
}
