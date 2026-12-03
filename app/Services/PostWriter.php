<?php

namespace App\Services;

use App\Models\FacebookCampaign;
use App\Models\FacebookPost;
use App\Models\Tilawa;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Drafts a post with Gemini from the campaign brief: its goal, tone, writing
 * rules and the lessons taken from earlier corrections. The draft lands in
 * Write, where it waits for an image and a read.
 */
class PostWriter
{
    /** Cache key prefix marking a model whose daily quota is used up. */
    private const EXHAUSTED_KEY = 'post-writer:exhausted:';

    /**
     * What each category asks of the writer.
     *
     * @var array<string, string>
     */
    private const BRIEFS = [
        'qari_story' => 'A true story from the life of one renowned Quran reciter: one moment or turning point, with verified names, places and years. Never invent quotes.',
        'story_part' => 'One episode of an ongoing story series about the history of Quran recitation (the radio, the great reciters, the recording of the mushaf). Title it as an episode and end on what the next episode will tell.',
        'hadith' => 'One authentic hadith about the Quran, its recitation or its people, quoted word for word with its source (book and number) in the body, then a short plain reflection.',
        'tafseer' => 'One verse explained simply: the verse word for word with its surah and number, then its meaning drawn from well-known tafsir (al-Sa\'di, Ibn Kathir, al-Tabari), naming the tafsir used.',
        'quran_fact' => 'One verifiable insight about the Quran (its words, order, structure or recitation) that a listener would be glad to learn, with where it can be checked.',
    ];

    public static function enabled(): bool
    {
        return filled(config('publishing.transcription.gemini.api_key'));
    }

    /**
     * Write a draft and keep it.
     */
    public function write(string $category, ?string $topic, ?Tilawa $tilawa, ?int $userId): FacebookPost
    {
        $campaign = FacebookCampaign::query()->active()->orderBy('id')->first()
            ?? FacebookCampaign::query()->orderBy('id')->first();

        if ($campaign === null) {
            throw new RuntimeException(__('Write the brief first.'));
        }

        $draft = $this->ask($this->prompt($campaign, $category, $topic, $tilawa));
        $hook = $this->text($draft, 'hook');
        $body = $this->text($draft, 'body');

        if (str_starts_with($body, $hook)) {
            $body = ltrim(mb_substr($body, mb_strlen($hook)));
        }

        return FacebookPost::query()->create([
            'facebook_campaign_id' => $campaign->id,
            'tilawa_id' => $tilawa?->id,
            'title' => Str::limit($this->text($draft, 'title') ?: $hook, 250, ''),
            'category' => $category,
            'status' => 'draft',
            'length' => in_array($draft['length'] ?? null, FacebookPost::LENGTHS, true) ? $draft['length'] : 'short',
            'hook' => $hook,
            'body' => $body !== '' ? $body : $this->text($draft, 'body'),
            'cta' => $this->text($draft, 'cta') ?: null,
            'hashtags' => $this->hashtags($this->text($draft, 'hashtags'), (string) $campaign->core_hashtags),
            'visual_brief' => $this->text($draft, 'visual_brief') ?: null,
            'image_prompt' => $this->text($draft, 'image_prompt') ?: null,
            'aspect_ratio' => in_array($draft['aspect_ratio'] ?? null, FacebookPost::ASPECT_RATIOS, true) ? $draft['aspect_ratio'] : '4:5',
            'alt_text' => $this->text($draft, 'alt_text') ?: null,
            'review_notes' => $this->text($draft, 'review_notes') ?: null,
            'created_by' => $userId,
        ]);
    }

    private function prompt(FacebookCampaign $campaign, string $category, ?string $topic, ?Tilawa $tilawa): string
    {
        $recent = FacebookPost::query()
            ->latest('id')
            ->limit((int) config('publishing.posts.writer.recent_titles', 60))
            ->pluck('title')
            ->map(fn (string $title) => '- '.$title)
            ->implode("\n");

        $label = FacebookPost::categoryMeta($category)['label'];
        $brief = self::BRIEFS[$category] ?? 'A post in the "'.$label.'" category of this campaign.';

        $parts = [
            'You write one Facebook post for Mojawad, an Arabic site of Quran recitations. Write it in clear, simple Modern Standard Arabic, following the campaign brief below exactly, including its lessons from earlier corrections.',
            "# Campaign brief\n".$campaign->instructionsDocument(),
            "# This post\nCategory: {$label}\n{$brief}",
        ];

        if (filled($topic)) {
            $parts[] = "# Topic chosen by the editor\n".trim($topic);
        }

        if ($tilawa !== null) {
            $parts[] = "# The recitation this post is about\n".implode("\n", array_filter([
                'Title: '.$tilawa->title_ar,
                $tilawa->qari ? 'Reciter: '.$tilawa->qari->name_ar : null,
                $tilawa->surah_name ? 'Surah: '.$tilawa->surah_name : null,
                $tilawa->ayah_from ? 'Verses: '.$tilawa->ayah_from.($tilawa->ayah_to ? '-'.$tilawa->ayah_to : '') : null,
                $tilawa->description_ar ? 'About it: '.Str::limit(strip_tags((string) $tilawa->description_ar), 600) : null,
            ]))."\nThe link to listen to it is added under the post automatically, so never write a URL. The post may invite the reader to listen to it.";
        }

        if ($recent !== '') {
            $parts[] = "# Already written (do not repeat these subjects or titles)\n".$recent;
        }

        $parts[] = <<<'RULES'
# Rules
- Only state facts you are sure of. Quote Quran verses and hadith word for word. If unsure of a detail, leave it out.
- The hook is the first line the reader sees before "See more": under 125 characters, and it must hold the reader on its own.
- The body comes right after the hook: never repeat the hook in it.
- Short paragraphs with a blank line between them. No emojis unless the brief asks for them.
- review_notes (Arabic) lists every fact, quote and source the editor should check before approving.
- image_prompt is in English, for an image generator: one atmospheric scene that fits the post. Never a real person's face, never any written text, letters or Quranic script in the image.
- alt_text (Arabic) describes that image in one sentence. visual_brief (Arabic) says in one line what the image shows.
- title is a short internal Arabic title for the editor's list.
- hashtags: 3 to 5 Arabic hashtags separated by spaces, including the campaign's core hashtags.

Answer with one JSON object only, with the keys: title, length ("short" or "long"), hook, body, cta, hashtags, image_prompt, aspect_ratio ("4:5" or "1:1"), visual_brief, alt_text, review_notes.
RULES;

        return implode("\n\n", $parts);
    }

    /**
     * Ask Gemini, falling back through the configured models. A model out of
     * quota is skipped for a while; a busy one is tried once more.
     *
     * @return array<string, mixed>
     */
    private function ask(string $prompt): array
    {
        $gemini = config('publishing.transcription.gemini');
        $lastError = 'no model configured';

        foreach ((array) config('publishing.posts.writer.models') as $model) {
            $model = trim($model);

            if ($model === '' || Cache::has(self::EXHAUSTED_KEY.$model)) {
                continue;
            }

            for ($attempt = 1; $attempt <= 2; $attempt++) {
                try {
                    $response = Http::timeout((int) config('publishing.posts.writer.timeout', 90))
                        ->withHeaders(['x-goog-api-key' => (string) $gemini['api_key']])
                        ->post(rtrim((string) $gemini['base_url'], '/').'/models/'.$model.':generateContent', [
                            'contents' => [['parts' => [['text' => $prompt]]]],
                            'generationConfig' => ['temperature' => 0.9, 'responseMimeType' => 'application/json'],
                        ]);
                } catch (ConnectionException $exception) {
                    $lastError = "{$model}: ".$exception->getMessage();

                    break;
                }

                if ($response->successful()) {
                    $draft = $this->parse((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''));

                    if ($draft !== null) {
                        return $draft;
                    }

                    $lastError = "{$model} returned an unreadable post";

                    continue;
                }

                $lastError = "{$model}: HTTP {$response->status()}";

                if ($response->status() === 429) {
                    Cache::put(self::EXHAUSTED_KEY.$model, true, now()->addHours(2));

                    break;
                }

                if (! in_array($response->status(), [500, 503], true)) {
                    break;
                }
            }
        }

        throw new RuntimeException('Post writing failed: '.$lastError);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parse(string $text): ?array
    {
        $text = trim((string) preg_replace('/^```(?:json)?|```$/m', '', trim($text)));
        $draft = json_decode($text, true);

        if (is_array($draft) && array_is_list($draft)) {
            $draft = $draft[0] ?? null;
        }

        if (! is_array($draft) || blank($draft['hook'] ?? null) || blank($draft['body'] ?? null)) {
            return null;
        }

        return $draft;
    }

    /**
     * @param  array<string, mixed>  $draft
     */
    private function text(array $draft, string $key): string
    {
        $value = $draft[$key] ?? '';

        if (is_array($value)) {
            $value = implode("\n", array_filter(array_map(fn ($line) => is_scalar($line) ? (string) $line : '', $value)));
        }

        return trim((string) $value);
    }

    /**
     * The written hashtags with the campaign's core ones, each once.
     */
    private function hashtags(string $written, string $core): ?string
    {
        $tags = collect(preg_split('/[\s,،]+/u', $core.' '.$written) ?: [])
            ->map(fn (string $tag) => trim($tag))
            ->filter()
            ->map(fn (string $tag) => str_starts_with($tag, '#') ? $tag : '#'.$tag)
            ->unique()
            ->values();

        return $tags->isEmpty() ? null : $tags->implode(' ');
    }
}
