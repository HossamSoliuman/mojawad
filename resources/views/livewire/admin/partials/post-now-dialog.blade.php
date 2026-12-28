{{-- Post on Facebook at once — an in-page confirmation, never the browser's confirm() --}}
@if($confirmingPostNowId !== null)
    <div class="modal-backdrop" wire:click.self="cancelPostNow" x-data @keydown.escape.window="$wire.cancelPostNow()">
        <div class="modal" style="max-width:480px">
            <div class="modal-title"><i class="fab fa-facebook" style="color:#1877f2"></i> {{ __('Publish on the Facebook page now?') }}</div>
            <p class="cb-modal-text">{{ __('It is uploaded now, goes live on the page as soon as it is there, and cannot be taken back from here.') }}</p>
            <div class="cb-modal-actions">
                <button type="button" wire:click="cancelPostNow" class="btn btn-ghost">{{ __('Cancel') }}</button>
                <button type="button" wire:click="postNow" class="btn btn-primary" wire:loading.attr="disabled" wire:target="postNow">
                    <i class="fas fa-paper-plane"></i> {{ __('Publish') }}
                </button>
            </div>
        </div>
    </div>
@endif
