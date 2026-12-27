<?php

namespace App\Livewire\Admin;

use App\Models\Channel;
use App\Models\ContentItem;
use App\Services\FacebookAutoPoster;
use App\Services\FacebookPublisher;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The channels content goes out to: switch one on or off, say which content
 * types it takes and where it lives.
 */
class ChannelSettings extends Component
{
    /** @var array<int, array{handle: string, url: string, accepts: list<string>}> */
    public array $forms = [];

    public function mount(): void
    {
        $this->forms = $this->channels->mapWithKeys(fn (Channel $channel) => [$channel->id => [
            'handle' => (string) $channel->handle,
            'url' => (string) $channel->url,
            'accepts' => array_values($channel->accepts ?? []),
        ]])->all();
    }

    /**
     * @return Collection<int, Channel>
     */
    #[Computed]
    public function channels(): Collection
    {
        return Channel::query()
            ->ordered()
            ->withCount([
                'deliveries as posted_count' => fn ($q) => $q->where('status', 'completed'),
                'deliveries as booked_count' => fn ($q) => $q->where('status', 'pending')->whereNotNull('scheduled_at'),
            ])
            ->get();
    }

    public function toggle(int $channelId): void
    {
        $channel = Channel::query()->findOrFail($channelId);
        $channel->update(['is_active' => ! $channel->is_active]);

        unset($this->channels);
        $this->dispatch('admin-toast', message: $channel->is_active ? __(':name is on.', ['name' => $channel->name]) : __(':name is off.', ['name' => $channel->name]), tone: 'success');
    }

    /**
     * Send approved content to the channel by itself, or stop. Only Facebook
     * can take it, and only while its page connection works.
     */
    public function toggleAutoPost(int $channelId, FacebookAutoPoster $poster): void
    {
        $channel = Channel::query()->where('key', 'facebook')->findOrFail($channelId);

        if (! $channel->auto_post) {
            $problem = FacebookPublisher::enabled()
                ? $poster->checkConnection()
                : __('Add the Facebook page id and access token before publishing.');

            if ($problem !== null) {
                $this->dispatch('admin-toast', message: $problem, tone: 'error');

                return;
            }
        }

        $channel->update(['auto_post' => ! $channel->auto_post]);

        unset($this->channels);
        $this->dispatch('admin-toast', message: $channel->auto_post ? __('Auto posting is on.') : __('Auto posting is off.'), tone: 'success');
    }

    public function save(int $channelId): void
    {
        $channel = Channel::query()->findOrFail($channelId);

        $this->validate([
            "forms.$channelId.handle" => ['nullable', 'string', 'max:120'],
            "forms.$channelId.url" => ['nullable', 'url', 'max:2048'],
            "forms.$channelId.accepts" => ['array'],
            "forms.$channelId.accepts.*" => [Rule::in([...ContentItem::TYPES, 'recitation'])],
        ], [], [
            "forms.$channelId.handle" => __('handle'),
            "forms.$channelId.url" => __('link'),
        ]);

        $form = $this->forms[$channelId];

        $channel->update([
            'handle' => filled($form['handle']) ? trim($form['handle']) : null,
            'url' => filled($form['url']) ? trim($form['url']) : null,
            'accepts' => array_values(array_unique($form['accepts'] ?? [])),
        ]);

        unset($this->channels);
        $this->dispatch('admin-toast', message: __('Saved'), tone: 'success');
    }

    public function render(): View
    {
        return view('livewire.admin.channel-settings', [
            'facebookProblem' => FacebookAutoPoster::problem(),
        ]);
    }
}
