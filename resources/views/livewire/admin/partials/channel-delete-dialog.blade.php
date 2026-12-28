{{-- Delete from a channel — an in-page confirmation, never the browser's confirm() --}}
@php($deleteFrom = $this->confirmingDeleteChannels())
@if($deleteFrom->isNotEmpty())
    <div class="modal-backdrop" wire:click.self="cancelChannelDelete" x-data @keydown.escape.window="$wire.cancelChannelDelete()">
        <div class="modal" style="max-width:480px">
            <div class="modal-title"><i class="fas fa-trash-can" style="color:var(--red)"></i> {{ $deleteFrom->count() === 1 ? __('Delete it from :channel?', ['channel' => $deleteFrom->first()->label()]) : __('Delete it from which channel?') }}</div>
            <p class="cb-modal-text">{{ __('It is removed for good, with its views, likes and comments. It stays here and is not posted again until you approve it or post it yourself.') }}</p>
            <div class="cb-modal-actions">
                <button type="button" wire:click="cancelChannelDelete" class="btn btn-ghost">{{ __('Cancel') }}</button>
                @foreach($deleteFrom as $channel)
                    <button type="button" wire:click="deleteFromChannel('{{ $channel->key }}')" class="btn btn-danger" wire:loading.attr="disabled" wire:target="deleteFromChannel" wire:key="delete-from-{{ $channel->key }}">
                        <span wire:loading.remove wire:target="deleteFromChannel('{{ $channel->key }}')"><i class="{{ $deleteFrom->count() === 1 ? 'fas fa-trash-can' : $channel->icon() }}"></i> {{ $deleteFrom->count() === 1 ? __('Delete') : $channel->label() }}</span>
                        <span wire:loading wire:target="deleteFromChannel('{{ $channel->key }}')"><i class="fas fa-spinner fa-spin"></i> {{ __('Deleting…') }}</span>
                    </button>
                @endforeach
            </div>
        </div>
    </div>
@endif
