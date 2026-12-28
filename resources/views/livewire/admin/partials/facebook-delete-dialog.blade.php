{{-- Delete from the Facebook page — an in-page confirmation, never the browser's confirm() --}}
@if($confirmingFacebookDeleteId !== null)
    <div class="modal-backdrop" wire:click.self="cancelFacebookDelete" x-data @keydown.escape.window="$wire.cancelFacebookDelete()">
        <div class="modal" style="max-width:480px">
            <div class="modal-title"><i class="fas fa-trash-can" style="color:var(--red)"></i> {{ __('Delete it from Facebook?') }}</div>
            <p class="cb-modal-text">{{ __('It is removed from the page for good, with its views, likes and comments. It stays here and is not posted again until you approve it or post it yourself.') }}</p>
            <div class="cb-modal-actions">
                <button type="button" wire:click="cancelFacebookDelete" class="btn btn-ghost">{{ __('Cancel') }}</button>
                <button type="button" wire:click="deleteFromFacebook" class="btn btn-danger" wire:loading.attr="disabled" wire:target="deleteFromFacebook">
                    <span wire:loading.remove wire:target="deleteFromFacebook"><i class="fas fa-trash-can"></i> {{ __('Delete') }}</span>
                    <span wire:loading wire:target="deleteFromFacebook"><i class="fas fa-spinner fa-spin"></i> {{ __('Deleting…') }}</span>
                </button>
            </div>
        </div>
    </div>
@endif
