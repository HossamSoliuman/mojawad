<?php

namespace App\Livewire\Admin;

use App\Models\Channel;
use App\Models\ContentItem;
use App\Services\AutoPoster;
use App\Services\FacebookAutoPoster;
use App\Services\YoutubeAutoPoster;
use App\Services\YoutubeConnection;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The channels content goes out to: switch one on or off, say which content
 * types it takes and where it lives, connect it and let it post by itself.
 */
class ChannelSettings extends Component
{
    /** @var array<int, array{handle: string, url: string, accepts: list<string>}> */
    public array $forms = [];

    public bool $editingYoutubeKeys = false;

    public string $youtubeClientId = '';

    public string $youtubeClientSecret = '';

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
     * Send approved content to the channel by itself, or stop. It can only be
     * switched on while the connection to the channel works.
     */
    public function toggleAutoPost(int $channelId): void
    {
        $channel = Channel::query()->findOrFail($channelId);
        $poster = $this->posters()[$channel->key] ?? abort(404);

        if (! $channel->auto_post) {
            $problem = $poster->isConnected() ? $poster->checkConnection() : $this->connectFirst($channel);

            if ($problem !== null) {
                $this->dispatch('admin-toast', message: $problem, tone: 'error');

                return;
            }
        }

        $channel->update(['auto_post' => ! $channel->auto_post]);

        unset($this->channels);
        $this->dispatch('admin-toast', message: $channel->auto_post ? __('Auto posting is on.') : __('Auto posting is off.'), tone: 'success');
    }

    public function editYoutubeKeys(YoutubeConnection $youtube): void
    {
        $this->youtubeClientId = (string) $youtube->clientId();
        $this->youtubeClientSecret = '';
        $this->resetValidation();
        $this->editingYoutubeKeys = true;
    }

    public function cancelYoutubeKeys(): void
    {
        $this->reset('editingYoutubeKeys', 'youtubeClientId', 'youtubeClientSecret');
        $this->resetValidation();
    }

    /**
     * Save the keys of the Google app, which are only good for the site's admin
     * to change.
     */
    public function saveYoutubeKeys(YoutubeConnection $youtube): void
    {
        abort_unless((bool) Auth::user()?->hasRole('admin'), 403);

        $this->youtubeClientId = trim($this->youtubeClientId);
        $this->youtubeClientSecret = trim($this->youtubeClientSecret);

        $this->validate([
            'youtubeClientId' => ['required', 'string', 'max:255', 'ends_with:.apps.googleusercontent.com'],
            'youtubeClientSecret' => ['required', 'string', 'max:255'],
        ], [
            'youtubeClientId.required' => __('Enter the client ID.'),
            'youtubeClientId.*' => __('The client ID ends with .apps.googleusercontent.com.'),
            'youtubeClientSecret.*' => __('Enter the client secret.'),
        ]);

        $youtube->saveKeys($this->youtubeClientId, $this->youtubeClientSecret);

        $this->cancelYoutubeKeys();
        $this->dispatch('admin-toast', message: __('Saved'), tone: 'success');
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

    public function render(YoutubeConnection $youtube): View
    {
        return view('livewire.admin.channel-settings', [
            'posters' => $this->posters(),
            'youtube' => $youtube,
        ]);
    }

    /**
     * The channels the app can post to by itself.
     *
     * @return array<string, AutoPoster>
     */
    private function posters(): array
    {
        return ['facebook' => app(FacebookAutoPoster::class), 'youtube' => app(YoutubeAutoPoster::class)];
    }

    private function connectFirst(Channel $channel): string
    {
        return $channel->key === 'facebook'
            ? __('Add the Facebook page id and access token before publishing.')
            : __('Connect :channel first.', ['channel' => $channel->label()]);
    }
}
