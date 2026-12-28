{{-- Post on a channel at once — an in-page confirmation, never the browser's confirm() --}}
@php($channel = $confirmingPostNowId === null ? null : $this->channels->firstWhere('key', $confirmingPostNowChannel))
@if($channel)
    <div class="modal-backdrop" wire:click.self="cancelPostNow" x-data @keydown.escape.window="$wire.cancelPostNow()">
        <div class="modal" style="max-width:480px">
            <div class="modal-title"><i class="{{ $channel->icon() }} is-brand-{{ $channel->key }}"></i> {{ __('Publish on :channel now?', ['channel' => $channel->label()]) }}</div>
            <p class="cb-modal-text">{{ __('It is uploaded now and goes live as soon as it is there.') }}</p>
            <div class="cb-modal-actions">
                <button type="button" wire:click="cancelPostNow" class="btn btn-ghost">{{ __('Cancel') }}</button>
                <button type="button" wire:click="postNow" class="btn btn-primary" wire:loading.attr="disabled" wire:target="postNow">
                    <i class="fas fa-paper-plane"></i> {{ __('Publish') }}
                </button>
            </div>
        </div>
    </div>
@endif
