@props(['searchable' => null])

{{--
    Advanced dropdown: the shared replacement for every native <select>.
    Pass <option> tags as the slot. wire:model, x-model, name, required and
    onchange go to the hidden native select; class, style and aria-label style
    and label the visible trigger.
--}}
@php
    $triggerAttributes = $attributes->only(['class', 'style', 'aria-label']);
    $selectAttributes = $attributes->except(['class', 'style']);
@endphp

<div class="xs" x-data="xSelect(@js($searchable))" x-on:xs-sync.window="read()">
    <select x-ref="select" tabindex="-1" aria-hidden="true" class="xs-native" x-on:change="read()" {{ $selectAttributes }}>
        {{ $slot }}
    </select>

    <button type="button" x-ref="trigger" {{ $triggerAttributes->class(['xs-trigger']) }}
            aria-haspopup="listbox" x-bind:aria-expanded="open" x-bind:class="{ 'is-open': open }"
            x-on:click="toggle()"
            x-on:keydown.down.prevent="openMenu()"
            x-on:keydown.up.prevent="openMenu()">
        <span class="xs-label" x-text="label"></span>
        <i class="fas fa-chevron-down xs-caret" aria-hidden="true"></i>
    </button>

    <template x-teleport="body">
        <div class="xs-panel" x-ref="panel" x-show="open" x-cloak tabindex="-1" role="listbox"
             x-bind:class="{ 'is-up': dropUp }" x-bind:style="panelStyle"
             x-transition:enter="xs-enter" x-transition:enter-start="xs-enter-start" x-transition:enter-end="xs-enter-end"
             x-transition:leave="xs-leave" x-transition:leave-start="xs-enter-end" x-transition:leave-end="xs-enter-start"
             x-on:click.outside="outside($event)"
             x-on:keydown.escape.prevent.stop="close()"
             x-on:keydown.tab="close(false)"
             x-on:keydown.down.prevent="move(1)"
             x-on:keydown.up.prevent="move(-1)"
             x-on:keydown.home.prevent="moveTo(0)"
             x-on:keydown.end.prevent="moveTo(filtered.length - 1)"
             x-on:keydown.enter.prevent="choose(active)">
            <label class="xs-search" x-show="searchable">
                <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
                <input type="text" x-ref="search" x-model="query" autocomplete="off" spellcheck="false"
                       placeholder="{{ __('Search…') }}" aria-label="{{ __('Search') }}">
                <button type="button" class="xs-clear" x-show="query" x-on:click="query = ''; $refs.search.focus()" aria-label="{{ __('Clear') }}">
                    <i class="fas fa-xmark" aria-hidden="true"></i>
                </button>
            </label>
            <ul class="xs-list" x-ref="list">
                <template x-for="(item, index) in filtered" x-bind:key="index + '|' + item.value">
                    <li role="option" class="xs-option" x-bind:data-index="index"
                        x-bind:aria-selected="item.value === value"
                        x-bind:class="{ 'is-active': index === active, 'is-selected': item.value === value, 'is-disabled': item.disabled, 'is-empty': item.value === '' }"
                        x-on:mousemove="active = index"
                        x-on:click="choose(index)">
                        <span x-text="item.label"></span>
                        <i class="fas fa-check xs-check" aria-hidden="true"></i>
                    </li>
                </template>
                <li class="xs-none" x-show="filtered.length === 0">{{ __('No matches') }}</li>
            </ul>
        </div>
    </template>
</div>
