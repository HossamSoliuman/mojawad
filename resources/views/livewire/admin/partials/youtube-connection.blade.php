{{--
    The link to the YouTube channel: the keys of the Google app first, then the
    channel's permission. Expects $youtube (YoutubeConnection).
--}}
@php($account = $youtube->channel())
@if($editingYoutubeKeys || ! $youtube->hasKeys())
    <form wire:submit="saveYoutubeKeys" class="chs-form chs-link">
        <label class="chs-field">
            <span>{{ __('Client ID') }}</span>
            <input type="text" class="cb-input {{ $errors->has('youtubeClientId') ? 'is-invalid' : '' }}" dir="ltr" autocomplete="off" spellcheck="false" wire:model="youtubeClientId" placeholder="….apps.googleusercontent.com">
        </label>
        @error('youtubeClientId')<p class="cb-err">{{ $message }}</p>@enderror
        <label class="chs-field">
            <span>{{ __('Client secret') }}</span>
            <div dir="ltr">
                <x-password-input class="cb-input {{ $errors->has('youtubeClientSecret') ? 'is-invalid' : '' }}" autocomplete="new-password" wire:model="youtubeClientSecret" />
            </div>
        </label>
        @error('youtubeClientSecret')<p class="cb-err">{{ $message }}</p>@enderror
        <div class="chs-field" x-data="{ copied: false }">
            <span>{{ __('Redirect address for the Google app') }}</span>
            <div class="chs-copy">
                <code dir="ltr">{{ $youtube->redirectUri() }}</code>
                <button type="button" class="btn-icon" title="{{ __('Copy') }}" aria-label="{{ __('Copy') }}"
                        @click="navigator.clipboard.writeText(@js($youtube->redirectUri())).then(() => { copied = true; setTimeout(() => copied = false, 1500) })">
                    <i class="fas" :class="copied ? 'fa-check' : 'fa-copy'"></i>
                </button>
            </div>
        </div>
        <div class="chs-actions">
            @if($youtube->hasKeys())
                <button type="button" class="btn btn-ghost btn-sm" wire:click="cancelYoutubeKeys">{{ __('Cancel') }}</button>
            @endif
            <button type="submit" class="btn btn-primary btn-sm" wire:loading.attr="disabled" wire:target="saveYoutubeKeys">{{ __('Save the keys') }}</button>
        </div>
    </form>
@else
    <div class="chs-link">
        @if($youtube->isConnected())
            <div class="chs-account">
                <i class="fas fa-circle-check"></i>
                <strong dir="auto">{{ $account['title'] ?? __('Connected') }}</strong>
            </div>
        @endif
        <div class="chs-actions">
            <button type="button" class="btn btn-ghost btn-sm" wire:click="editYoutubeKeys">{{ __('Change the keys') }}</button>
            <a href="{{ route('admin.channels.youtube.connect') }}" class="btn {{ $youtube->isConnected() ? 'btn-ghost' : 'btn-primary' }} btn-sm">
                <i class="fab fa-youtube"></i> {{ $youtube->isConnected() ? __('Connect again') : __('Connect YouTube') }}
            </a>
        </div>
    </div>
@endif
