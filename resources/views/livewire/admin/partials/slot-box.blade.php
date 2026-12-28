{{--
    The slot of an approved piece: when it goes out, a time of its own, and
    posting it on a channel at once. Expects $item, $slot (local), $desk and
    $timezone; $kahf is optional.
--}}
@php($kahf ??= false)
@php($chosen = $item->chosenSlot() !== null)
@php($auto = $this->channels->where('auto_post', true)->map->label()->join(__(', '), __(' and ')))
<div class="lv-slot-box {{ $kahf ? 'is-kahf' : '' }}">
    <i class="{{ $kahf ? 'fas fa-book-quran' : 'far fa-calendar-check' }}"></i>
    @if($slotDraft === null)
        <div>
            <strong>{{ $desk->dayLabel($slot) }} · {{ $slot->translatedFormat('j F') }} · {{ $slot->translatedFormat('g:i A') }}</strong>
            <span>
                @if($chosen)
                    {{ $auto ? __('The time you chose. It goes out on :channels by itself.', ['channels' => $auto]) : __('The time you chose. Schedule it on each platform for this time.') }}
                @elseif($kahf)
                    {{ __('Kept for Friday, the day of Al-Kahf.') }}
                @else
                    {{ $auto ? __('Its planned slot. It goes out on :channels by itself.', ['channels' => $auto]) : __('Its planned slot. Schedule it on each platform for this time.') }}
                @endif
            </span>
            <div class="lv-slot-actions">
                @foreach($this->postNowChannels($item) as $channel)
                    <button type="button" class="btn btn-primary btn-sm" wire:click="confirmPostNow({{ $item->id }}, '{{ $channel->key }}')" wire:key="post-now-{{ $item->id }}-{{ $channel->key }}">
                        <i class="{{ $channel->icon() }}"></i> {{ __('Post now on :channel', ['channel' => $channel->label()]) }}
                    </button>
                @endforeach
                <button type="button" class="btn btn-ghost btn-sm" wire:click="editSlot" wire:loading.attr="disabled" wire:target="editSlot">
                    <i class="fas fa-pen"></i> {{ __('Change the time') }}
                </button>
            </div>
        </div>
    @else
        <div>
            <x-date-time wire:model="slotDraft" :timezone="$timezone" class="{{ $errors->has('slotDraft') ? 'is-invalid' : '' }}" aria-label="{{ __('Goes live at') }}" />
            @error('slotDraft')<p class="cb-err">{{ $message }}</p>@enderror
            <div class="lv-slot-actions">
                <button type="button" class="btn btn-primary btn-sm" wire:click="saveSlot" wire:loading.attr="disabled" wire:target="saveSlot">
                    <i class="fas fa-check"></i> {{ __('Save') }}
                </button>
                @if($chosen)
                    <button type="button" class="btn btn-ghost btn-sm" wire:click="resetSlot" wire:loading.attr="disabled" wire:target="resetSlot">
                        <i class="fas fa-wand-magic-sparkles"></i> {{ __('Automatic time') }}
                    </button>
                @endif
                <button type="button" class="btn btn-ghost btn-sm" wire:click="cancelSlot">{{ __('Cancel') }}</button>
            </div>
        </div>
    @endif
</div>
