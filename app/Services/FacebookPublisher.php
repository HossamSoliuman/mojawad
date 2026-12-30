<?php

namespace App\Services;

use App\Exceptions\FacebookPublishException;
use App\Models\Delivery;
use App\Models\VideoClip;
use App\Support\FacebookSchedule;
use Carbon\CarbonInterface;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Uploads shorts to the Facebook page, either live at once or held by Facebook
 * until their time. Files are streamed, never read whole. Long videos only go
 * to YouTube.
 */
class FacebookPublisher
{
    public function __construct(private ShortDesk $shorts) {}

    public static function enabled(): bool
    {
        return filled(config('publishing.facebook.page_id'))
            && filled(config('publishing.facebook.access_token'));
    }

    /**
     * The returned `goes_live_at` is null when the video went live at once.
     *
     * @return array{id: string, url: string, goes_live_at: ?CarbonInterface}
     */
    public function publish(Delivery $publication, ?CarbonInterface $goesLiveAt = null): array
    {
        $subject = $publication->contentItem?->subject;

        return match (true) {
            $subject instanceof VideoClip => $this->publishReel($subject, $goesLiveAt),
            default => throw new RuntimeException('No video to publish.'),
        };
    }

    /**
     * @return array{id: string, url: string, goes_live_at: ?CarbonInterface}
     */
    private function publishReel(VideoClip $clip, ?CarbonInterface $goesLiveAt): array
    {
        $path = $this->shorts->videoPath($clip);

        if ($path === null) {
            throw new RuntimeException("Short video missing: {$clip->output_path}");
        }

        $endpoint = $this->endpoint('graph.facebook.com', 'video_reels');
        $session = $this->send($endpoint, ['upload_phase' => 'start']);
        $id = $this->videoId($session);

        $this->read($this->request()
            ->withHeaders([
                'Authorization' => 'OAuth '.$this->token(),
                'offset' => '0',
                'file_size' => (string) filesize($path),
            ])
            ->withBody(Utils::streamFor(Utils::tryFopen($path, 'rb')), 'application/octet-stream')
            ->post((string) $session->json('upload_url')));

        $held = FacebookSchedule::canHold($goesLiveAt);

        $this->send($endpoint, [
            'upload_phase' => 'finish',
            'video_id' => $id,
            'description' => $this->shorts->copy($clip)['facebook_text'],
        ] + ($held
            ? ['video_state' => 'SCHEDULED', 'scheduled_publish_time' => $goesLiveAt->getTimestamp()]
            : ['video_state' => 'PUBLISHED']));

        return ['id' => $id, 'url' => "https://www.facebook.com/reel/{$id}", 'goes_live_at' => $held ? $goesLiveAt : null];
    }

    /**
     * @param  array<string, string|int>  $fields
     */
    private function send(string $endpoint, array $fields): Response
    {
        return $this->read($this->request()->asForm()->post($endpoint, ['access_token' => $this->token()] + $fields));
    }

    private function read(Response $response): Response
    {
        if ($response->failed()) {
            throw FacebookPublishException::rejected($response);
        }

        return $response;
    }

    private function videoId(Response $response): string
    {
        $id = (string) $response->json('video_id');

        if ($id === '') {
            throw new RuntimeException('Facebook did not return a video id.');
        }

        return $id;
    }

    private function request(): PendingRequest
    {
        return Http::timeout((int) config('publishing.render_timeout'));
    }

    private function endpoint(string $host, string $edge): string
    {
        return "https://{$host}/".config('publishing.facebook.graph_version').'/'.config('publishing.facebook.page_id')."/{$edge}";
    }

    private function token(): string
    {
        return (string) config('publishing.facebook.access_token');
    }
}
