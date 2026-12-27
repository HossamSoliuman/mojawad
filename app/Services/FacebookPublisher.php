<?php

namespace App\Services;

use App\Exceptions\FacebookPublishException;
use App\Models\Delivery;
use App\Models\Tilawa;
use App\Models\VideoClip;
use App\Support\FacebookSchedule;
use Carbon\CarbonInterface;
use GuzzleHttp\Psr7\LimitStream;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Uploads long videos and shorts to the Facebook page, either live at once or
 * held by Facebook until their time. Files are sent in pieces or streamed,
 * never read whole.
 */
class FacebookPublisher
{
    public function __construct(private ShortDesk $shorts, private LongVideoDesk $longVideos) {}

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
            $subject instanceof Tilawa => $this->publishVideo($subject, $publication->meta ?? [], $goesLiveAt),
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
     * @param  array{title?: string, description?: string}  $meta
     * @return array{id: string, url: string, goes_live_at: ?CarbonInterface}
     */
    private function publishVideo(Tilawa $tilawa, array $meta, ?CarbonInterface $goesLiveAt): array
    {
        $path = Storage::disk(config('publishing.disk'))->path((string) $tilawa->brand_video_path);

        if (blank($tilawa->brand_video_path) || ! is_file($path)) {
            throw new RuntimeException("Branded video missing: {$tilawa->brand_video_path}");
        }

        $endpoint = $this->endpoint('graph-video.facebook.com', 'videos');
        $session = $this->send($endpoint, ['upload_phase' => 'start', 'file_size' => filesize($path)]);
        $id = $this->videoId($session);

        $this->transfer($endpoint, $path, $session);

        $held = FacebookSchedule::canHold($goesLiveAt);

        $this->send($endpoint, [
            'upload_phase' => 'finish',
            'upload_session_id' => (string) $session->json('upload_session_id'),
            'title' => filled($meta['title'] ?? null) ? $meta['title'] : $tilawa->title_ar,
            'description' => filled($meta['description'] ?? null) ? $meta['description'] : $this->longVideos->copy($tilawa)['facebook_text'],
        ] + ($held
            ? ['published' => 'false', 'unpublished_content_type' => 'SCHEDULED', 'scheduled_publish_time' => $goesLiveAt->getTimestamp()]
            : []));

        return ['id' => $id, 'url' => "https://www.facebook.com/{$id}", 'goes_live_at' => $held ? $goesLiveAt : null];
    }

    /**
     * Send the file piece by piece: Facebook answers each piece with the range
     * it wants next, until the range is empty.
     */
    private function transfer(string $endpoint, string $path, Response $session): void
    {
        $from = (int) $session->json('start_offset');
        $to = (int) $session->json('end_offset');

        while ($from < $to) {
            $piece = new LimitStream(Utils::streamFor(Utils::tryFopen($path, 'rb')), $to - $from, $from);

            $next = $this->read($this->request()
                ->attach('video_file_chunk', $piece, basename($path))
                ->post($endpoint, [
                    'access_token' => $this->token(),
                    'upload_phase' => 'transfer',
                    'upload_session_id' => (string) $session->json('upload_session_id'),
                    'start_offset' => $from,
                ]));

            if ((int) $next->json('start_offset') <= $from) {
                throw new RuntimeException('The upload to Facebook stopped moving.');
            }

            $from = (int) $next->json('start_offset');
            $to = (int) $next->json('end_offset');
        }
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
