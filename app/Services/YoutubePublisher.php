<?php

namespace App\Services;

use App\Exceptions\YoutubeException;
use App\Models\Delivery;
use App\Models\Tilawa;
use App\Models\VideoClip;
use Carbon\CarbonInterface;
use GuzzleHttp\Psr7\LimitStream;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Throwable;

/**
 * Uploads long videos and shorts to the YouTube channel, either public at once
 * or held by YouTube until their time. YouTube itself files a vertical video
 * of up to three minutes under Shorts.
 */
class YoutubePublisher
{
    private const API = 'https://www.googleapis.com/youtube/v3';

    private const UPLOAD_API = 'https://www.googleapis.com/upload/youtube/v3';

    /** Bytes sent per request. YouTube only takes multiples of 256 KB. */
    private const PIECE = 16 * 1024 * 1024;

    /** Seconds one piece may take. */
    private const PIECE_TIMEOUT = 600;

    /** Interruptions in a row after which an upload is given up. */
    private const MAX_INTERRUPTIONS = 5;

    private const TITLE_LIMIT = 100;

    private const DESCRIPTION_BYTES = 5000;

    /** Seconds a time must be ahead for YouTube to be asked to hold the video. */
    private const MIN_SECONDS_AHEAD = 120;

    public function __construct(
        private YoutubeConnection $connection,
        private ShortDesk $shorts,
        private LongVideoDesk $longVideos,
        private YoutubeTexts $texts,
    ) {}

    public static function enabled(): bool
    {
        return app(YoutubeConnection::class)->isConnected();
    }

    public static function canHold(?CarbonInterface $goesLiveAt): bool
    {
        return $goesLiveAt !== null && $goesLiveAt->getTimestamp() >= now()->getTimestamp() + self::MIN_SECONDS_AHEAD;
    }

    /**
     * The returned `goes_live_at` is null when the video went out at once.
     *
     * @return array{id: string, url: string, goes_live_at: ?CarbonInterface}
     */
    public function publish(Delivery $publication, ?CarbonInterface $goesLiveAt = null): array
    {
        $subject = $publication->contentItem?->subject;

        return match (true) {
            $subject instanceof VideoClip => $this->publishShort($subject, $goesLiveAt),
            $subject instanceof Tilawa => $this->publishLongVideo($subject, $publication->meta ?? [], $goesLiveAt),
            default => throw new RuntimeException('No video to publish.'),
        };
    }

    /**
     * Removes a video from the channel. One that is already gone counts as removed.
     */
    public function delete(string $id): void
    {
        $response = $this->connection->request()->delete(self::API.'/videos?'.http_build_query(['id' => $id]));

        if ($response->failed() && ! $response->notFound()) {
            throw YoutubeException::rejected($response);
        }
    }

    /**
     * @return array{id: string, url: string, goes_live_at: ?CarbonInterface}
     */
    private function publishShort(VideoClip $clip, ?CarbonInterface $goesLiveAt): array
    {
        $path = $this->shorts->videoPath($clip);

        if ($path === null) {
            throw new RuntimeException("Short video missing: {$clip->output_path}");
        }

        $copy = $this->shorts->copy($clip);
        $video = $this->upload($path, [
            'title' => $copy['youtube_title'],
            'description' => $copy['youtube_description'],
            'tags' => $clip->tilawa === null ? [] : $this->texts->tags($clip->tilawa),
        ], $goesLiveAt);

        return ['url' => "https://www.youtube.com/shorts/{$video['id']}"] + $video;
    }

    /**
     * @param  array{title?: string, description?: string}  $meta
     * @return array{id: string, url: string, goes_live_at: ?CarbonInterface}
     */
    private function publishLongVideo(Tilawa $tilawa, array $meta, ?CarbonInterface $goesLiveAt): array
    {
        $path = Storage::disk(config('publishing.disk'))->path((string) $tilawa->brand_video_path);

        if (blank($tilawa->brand_video_path) || ! is_file($path)) {
            throw new RuntimeException("Branded video missing: {$tilawa->brand_video_path}");
        }

        $video = $this->upload($path, $this->longVideoTexts($tilawa, $meta), $goesLiveAt);

        $this->addCaptions($video['id'], $tilawa);

        return ['url' => "https://youtu.be/{$video['id']}"] + $video;
    }

    /**
     * Write the texts of a long video that is already on YouTube again. When it
     * goes live and everything else about it stays as it is. Returns the title.
     */
    public function refreshTexts(Delivery $publication): string
    {
        $tilawa = $publication->contentItem?->subject;

        if (! $tilawa instanceof Tilawa || blank($publication->external_id)) {
            throw new YoutubeException(__('Only long videos on YouTube can get new texts.'));
        }

        $texts = $this->details($this->longVideoTexts($tilawa, $publication->meta ?? []));
        $response = $this->connection->request()->put(
            self::API.'/videos?'.http_build_query(['part' => implode(',', array_keys($texts))]),
            ['id' => $publication->external_id] + $texts,
        );

        if ($response->failed()) {
            throw YoutubeException::rejected($response);
        }

        return $texts['snippet']['title'];
    }

    /**
     * @param  array{title?: string, description?: string}  $meta
     * @return array{title: string, description: string, tags: list<string>, localizations: array<string, array{title: string, description: string}>}
     */
    private function longVideoTexts(Tilawa $tilawa, array $meta): array
    {
        $copy = $this->longVideos->copy($tilawa);

        return [
            'title' => filled($meta['title'] ?? null) ? $meta['title'] : $copy['youtube_title'],
            'description' => filled($meta['description'] ?? null) ? $meta['description'] : $copy['youtube_description'],
            'tags' => $this->texts->tags($tilawa),
            'localizations' => $this->texts->localizations($tilawa),
        ];
    }

    /**
     * The texts the way YouTube takes them.
     *
     * @param  array{title: string, description: string, tags?: list<string>, localizations?: array<string, array{title: string, description: string}>}  $texts
     * @return array{snippet: array<string, mixed>, localizations?: array<string, array{title: string, description: string}>}
     */
    private function details(array $texts): array
    {
        $within = fn (array $texts): array => [
            'title' => rtrim(Str::substr($this->plain($texts['title']), 0, self::TITLE_LIMIT)),
            'description' => mb_strcut($this->plain($texts['description']), 0, self::DESCRIPTION_BYTES),
        ];

        return array_filter([
            'snippet' => $within($texts) + [
                'tags' => $texts['tags'] ?? [],
                'categoryId' => (string) config('publishing.youtube.category_id'),
                'defaultLanguage' => 'ar',
                'defaultAudioLanguage' => 'ar',
            ],
            'localizations' => array_map($within, $texts['localizations'] ?? []),
        ]);
    }

    /**
     * @param  array{title: string, description: string, tags?: list<string>, localizations?: array<string, array{title: string, description: string}>}  $texts
     * @return array{id: string, goes_live_at: ?CarbonInterface}
     */
    private function upload(string $path, array $texts, ?CarbonInterface $goesLiveAt): array
    {
        $privacy = (string) config('publishing.youtube.privacy_status');
        $held = $privacy === 'public' && self::canHold($goesLiveAt);
        $size = (int) filesize($path);
        $details = $this->details($texts) + [
            'status' => [
                'privacyStatus' => $held ? 'private' : $privacy,
                'selfDeclaredMadeForKids' => (bool) config('publishing.youtube.made_for_kids'),
            ] + ($held ? ['publishAt' => $goesLiveAt->copy()->utc()->format('Y-m-d\TH:i:s\Z')] : []),
            'paidProductPlacementDetails' => ['hasPaidProductPlacement' => false],
        ];

        $session = $this->connection->request()
            ->withHeaders(['X-Upload-Content-Length' => (string) $size, 'X-Upload-Content-Type' => 'video/mp4'])
            ->post(self::UPLOAD_API.'/videos?'.http_build_query(['uploadType' => 'resumable', 'part' => implode(',', array_keys($details))]), $details);

        if (! $session->successful()) {
            throw YoutubeException::rejected($session);
        }

        $id = (string) $this->transfer($session->header('Location'), $path, $size)->json('id');

        if ($id === '') {
            throw new RuntimeException('YouTube did not return a video id.');
        }

        return ['id' => $id, 'goes_live_at' => $held ? $goesLiveAt : null];
    }

    /**
     * Send the file piece by piece. After an interruption YouTube is asked how
     * much it has, and the upload goes on from there, so nothing is sent twice.
     */
    private function transfer(string $session, string $path, int $size): Response
    {
        $from = 0;
        $interruptions = 0;
        $interrupted = false;

        while (true) {
            $response = $interrupted
                ? $this->askProgress($session, $size)
                : $this->sendPiece($session, $path, $from, $size);

            if ($response?->successful()) {
                return $response;
            }

            if ($response !== null && $response->status() !== 308 && ! $response->serverError()) {
                throw YoutubeException::rejected($response);
            }

            $received = $response?->status() === 308 ? $this->received($response) : $from;

            if ($received > $from) {
                $interruptions = 0;
                $interrupted = false;
                $from = $received;

                continue;
            }

            if ($interrupted && $response?->status() === 308) {
                $interrupted = false;

                continue;
            }

            if (++$interruptions > self::MAX_INTERRUPTIONS) {
                throw new RuntimeException(__('The upload to YouTube kept breaking off.'));
            }

            $interrupted = true;
            Sleep::for(2 ** $interruptions)->seconds();
        }
    }

    /**
     * Null when the connection broke before an answer came.
     */
    private function sendPiece(string $session, string $path, int $from, int $size): ?Response
    {
        $length = min(self::PIECE, $size - $from);
        $piece = new LimitStream(Utils::streamFor(Utils::tryFopen($path, 'rb')), $length, $from);

        return $this->put($session, $piece, 'bytes '.$from.'-'.($from + $length - 1).'/'.$size);
    }

    private function askProgress(string $session, int $size): ?Response
    {
        return $this->put($session, Utils::streamFor(''), "bytes */{$size}");
    }

    private function put(string $session, StreamInterface $body, string $range): ?Response
    {
        try {
            return $this->connection->request(self::PIECE_TIMEOUT)
                ->withHeaders(['Content-Range' => $range])
                ->withBody($body, 'video/mp4')
                ->put($session);
        } catch (ConnectionException) {
            return null;
        }
    }

    /**
     * How many bytes YouTube has, from its "bytes=0-N" answer. No range means none.
     */
    private function received(Response $response): int
    {
        return preg_match('/-(\d+)$/', $response->header('Range'), $matches) === 1 ? (int) $matches[1] + 1 : 0;
    }

    /**
     * The subtitles are a bonus: the video is out by now, so a refusal is only
     * reported.
     */
    private function addCaptions(string $videoId, Tilawa $tilawa): void
    {
        $path = Storage::disk(config('publishing.disk'))->path((string) $tilawa->subtitle_path);

        if (blank($tilawa->subtitle_path) || ! is_file($path)) {
            return;
        }

        $boundary = 'captions-'.Str::random(20);
        $details = json_encode(['snippet' => ['videoId' => $videoId, 'language' => 'ar', 'name' => 'العربية']]);
        $body = "--{$boundary}\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n{$details}\r\n"
            ."--{$boundary}\r\nContent-Type: text/vtt\r\n\r\n".file_get_contents($path)."\r\n--{$boundary}--";

        try {
            $this->connection->request()
                ->withBody($body, "multipart/related; boundary={$boundary}")
                ->post(self::UPLOAD_API.'/captions?'.http_build_query(['uploadType' => 'multipart', 'part' => 'snippet']))
                ->throw();
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * YouTube refuses titles and descriptions with angle brackets in them.
     */
    private function plain(string $text): string
    {
        return trim(str_replace(['<', '>'], '', $text));
    }
}
