<div class="chs">
    @foreach($this->channels as $channel)
        <article class="chs-card {{ $channel->is_active ? '' : 'is-off' }}" wire:key="channel-{{ $channel->id }}">
            <header class="chs-head">
                <span class="chs-icon chs-icon--{{ $channel->key }}"><i class="{{ $channel->icon() }}"></i></span>
                <div class="chs-name">
                    <h2>{{ $channel->name }}</h2>
                    <span class="cb-pill {{ $channel->isAuto() || $channel->auto_post ? 'cb-pill--live' : '' }}">{{ $channel->isAuto() || $channel->auto_post ? __('Automatic') : __('Posted by hand') }}</span>
                </div>
                <button type="button" role="switch" aria-checked="{{ $channel->is_active ? 'true' : 'false' }}"
                        aria-label="{{ $channel->is_active ? __('Turn off') : __('Turn on') }}: {{ $channel->name }}"
                        class="status-toggle {{ $channel->is_active ? 'is-on' : '' }}" wire:click="toggle({{ $channel->id }})">
                    <span class="status-toggle-track"><span class="status-toggle-knob"></span></span>
                    <span>{{ $channel->is_active ? __('On') : __('Off') }}</span>
                </button>
            </header>

            <dl class="chs-stats">
                <div><dt>{{ __('Posted') }}</dt><dd>{{ number_format($channel->posted_count) }}</dd></div>
                <div><dt>{{ __('Booked') }}</dt><dd>{{ number_format($channel->booked_count) }}</dd></div>
            </dl>

            @if($channel->key === 'youtube')
                @include('livewire.admin.partials.youtube-connection')
            @endif

            @if($poster = $posters[$channel->key] ?? null)
                <div class="chs-auto">
                    <span id="chs-auto-{{ $channel->id }}">{{ __('Post approved content automatically') }}</span>
                    <button type="button" role="switch" aria-checked="{{ $channel->auto_post ? 'true' : 'false' }}" aria-labelledby="chs-auto-{{ $channel->id }}"
                            class="status-toggle {{ $channel->auto_post ? 'is-on' : '' }}" wire:click="toggleAutoPost({{ $channel->id }})" wire:loading.attr="disabled" wire:target="toggleAutoPost">
                        <span class="status-toggle-track"><span class="status-toggle-knob"></span></span>
                        <span>{{ $channel->auto_post ? __('On') : __('Off') }}</span>
                    </button>
                </div>
                @if($channel->auto_post && $poster->problem())
                    <p class="cb-err">{{ __('Posting is on hold. :channel answered: :error', ['channel' => $channel->label(), 'error' => $poster->problem()]) }}</p>
                @endif
            @endif

            <form wire:submit="save({{ $channel->id }})" class="chs-form">
                <fieldset class="chs-types">
                    <legend>{{ __('Takes') }}</legend>
                    @foreach(($channel->key === 'site' ? ['recitation'] : []) + [1 => 'long_video', 2 => 'short', 3 => 'post'] as $type)
                        <label class="chs-type">
                            <input type="checkbox" value="{{ $type }}" wire:model="forms.{{ $channel->id }}.accepts">
                            <span>{{ $type === 'recitation' ? __('Recitations') : \App\Models\ContentItem::typeName($type) }}</span>
                        </label>
                    @endforeach
                </fieldset>
                <label class="chs-field">
                    <span>{{ __('Handle') }}</span>
                    <input type="text" class="cb-input" wire:model="forms.{{ $channel->id }}.handle" placeholder="@mojawad">
                </label>
                <label class="chs-field">
                    <span>{{ __('Link') }}</span>
                    <input type="url" class="cb-input" wire:model="forms.{{ $channel->id }}.url" placeholder="https://">
                </label>
                @error("forms.{$channel->id}.url")<p class="cb-err">{{ $message }}</p>@enderror
                @error("forms.{$channel->id}.handle")<p class="cb-err">{{ $message }}</p>@enderror
                <div class="chs-actions">
                    @if($channel->url)
                        <a href="{{ $channel->url }}" target="_blank" rel="noopener" class="cb-ch-link"><i class="fas fa-arrow-up-right-from-square"></i> {{ __('Open') }}</a>
                    @endif
                    <button type="submit" class="btn btn-primary btn-sm" wire:loading.attr="disabled" wire:target="save({{ $channel->id }})">{{ __('Save') }}</button>
                </div>
            </form>
        </article>
    @endforeach
</div>
