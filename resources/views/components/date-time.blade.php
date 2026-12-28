@props(['timezone' => null])

{{--
    Date and time picker: the shared replacement for every native
    datetime-local input. wire:model, x-model and name go to the hidden input,
    which holds local Y-m-d\TH:i text; class, style and aria-label style and
    label the visible trigger. Days before today (in `timezone`) are closed.
--}}
@php
    $triggerAttributes = $attributes->only(['class', 'style', 'aria-label', 'aria-invalid']);
    $inputAttributes = $attributes->except(['class', 'style', 'aria-label', 'aria-invalid']);
@endphp

<div class="dt" x-data="xDateTime(@js(now($timezone ?? config('app.timezone'))->format('Y-m-d\TH:i')))" x-on:xs-sync.window="open || read()">
    <input type="text" x-ref="input" class="dt-native" tabindex="-1" aria-hidden="true" autocomplete="off" {{ $inputAttributes }}>

    <button type="button" x-ref="trigger" {{ $triggerAttributes->class(['dt-trigger']) }}
            aria-haspopup="dialog" x-bind:aria-expanded="open" x-bind:class="{ 'is-open': open, 'is-empty': ! label }"
            x-on:click="toggle()">
        <i class="far fa-calendar" aria-hidden="true"></i>
        <span x-text="label || @js(__('Choose a day and a time'))"></span>
    </button>

    <template x-teleport="body">
        <div class="xs-panel dt-panel" x-ref="panel" x-show="open" x-cloak tabindex="-1" role="dialog" aria-label="{{ __('Choose a day and a time') }}"
             x-bind:class="{ 'is-up': dropUp }" x-bind:style="panelStyle"
             x-transition:enter="xs-enter" x-transition:enter-start="xs-enter-start" x-transition:enter-end="xs-enter-end"
             x-transition:leave="xs-leave" x-transition:leave-start="xs-enter-end" x-transition:leave-end="xs-enter-start"
             x-on:click.outside="outside($event)"
             x-on:keydown.escape.prevent.stop="close()">
            <div class="dt-head">
                <button type="button" class="dt-nav" x-on:click="shiftMonth(-1)" x-bind:disabled="atFirstMonth" aria-label="{{ __('Previous month') }}"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>
                <strong x-text="monthLabel" aria-live="polite"></strong>
                <button type="button" class="dt-nav" x-on:click="shiftMonth(1)" aria-label="{{ __('Next month') }}"><i class="fas fa-chevron-right" aria-hidden="true"></i></button>
            </div>

            <div class="dt-week" aria-hidden="true">
                <template x-for="weekday in weekdays" x-bind:key="weekday.key">
                    <span x-text="weekday.short" x-bind:title="weekday.long"></span>
                </template>
            </div>

            <div class="dt-days" x-ref="days" x-on:keydown="walk($event)">
                <template x-for="cell in cells" x-bind:key="cell.key">
                    <button type="button" class="dt-day" x-text="cell.day" x-bind:data-key="cell.key"
                            x-bind:aria-label="cell.label" x-bind:aria-pressed="cell.selected" x-bind:disabled="cell.disabled"
                            x-bind:class="{ 'is-outside': cell.outside, 'is-today': cell.today, 'is-selected': cell.selected }"
                            x-on:click="pickDay(cell.key)"></button>
                </template>
            </div>

            <div class="dt-time">
                <div class="dt-clock" dir="ltr">
                    <div class="dt-step">
                        <button type="button" x-on:click="shiftHour(1)" aria-label="{{ __('Hour later') }}"><i class="fas fa-chevron-up" aria-hidden="true"></i></button>
                        <input type="text" inputmode="numeric" maxlength="2" x-bind:value="hour" x-on:change.stop="typeHour($el)" x-on:input.stop x-on:focus="$el.select()"
                               x-on:keydown.up.prevent="shiftHour(1)" x-on:keydown.down.prevent="shiftHour(-1)" aria-label="{{ __('Hour') }}">
                        <button type="button" x-on:click="shiftHour(-1)" aria-label="{{ __('Hour earlier') }}"><i class="fas fa-chevron-down" aria-hidden="true"></i></button>
                    </div>
                    <span class="dt-colon" aria-hidden="true">:</span>
                    <div class="dt-step">
                        <button type="button" x-on:click="shiftMinute(1)" aria-label="{{ __('Minutes later') }}"><i class="fas fa-chevron-up" aria-hidden="true"></i></button>
                        <input type="text" inputmode="numeric" maxlength="2" x-bind:value="minute" x-on:change.stop="typeMinute($el)" x-on:input.stop x-on:focus="$el.select()"
                               x-on:keydown.up.prevent="shiftMinute(1)" x-on:keydown.down.prevent="shiftMinute(-1)" aria-label="{{ __('Minutes') }}">
                        <button type="button" x-on:click="shiftMinute(-1)" aria-label="{{ __('Minutes earlier') }}"><i class="fas fa-chevron-down" aria-hidden="true"></i></button>
                    </div>
                </div>
                <div class="dt-half" role="group" aria-label="{{ __('Morning or evening') }}">
                    <button type="button" x-on:click="setAfternoon(false)" x-bind:class="{ 'is-on': ! afternoon }" x-bind:aria-pressed="! afternoon">{{ __('AM') }}</button>
                    <button type="button" x-on:click="setAfternoon(true)" x-bind:class="{ 'is-on': afternoon }" x-bind:aria-pressed="afternoon">{{ __('PM') }}</button>
                </div>
                <button type="button" class="btn btn-primary btn-sm dt-done" x-on:click="close()">{{ __('Done') }}</button>
            </div>
        </div>
    </template>
</div>
