@php
    $i18n = [
        'saved' => __('Saved'),
        'saving' => __('Saving…'),
        'unsaved' => __('Unsaved'),
        'saveFailed' => __('Not saved, retrying'),
        'cutAdded' => __('Cut added.'),
        'cutRemoved' => __('Cut removed.'),
        'pausesShortened' => __(':count pauses shortened.'),
        'noPauses' => __('No long pauses left in the short.'),
        'inSet' => __('Start set.'),
        'outSet' => __('End set.'),
        'markCut' => __('Cut starts here. Press X again where it ends.'),
        'tooLong' => __('Too long'),
        'tooShort' => __('Too short'),
        'loadingWave' => __('Reading the recitation…'),
        'waveFailed' => __('The waveform could not be read.'),
        'tapDone' => __('Every word is timed.'),
        'nothingToUndo' => __('Nothing to undo.'),
        'nothingToRedo' => __('Nothing to redo.'),
        'undone' => __('Undone.'),
        'redone' => __('Redone.'),
        'shifted' => __('Words moved :ms ms.'),
        'lineRemoved' => __('Line removed.'),
        'selectFirst' => __('Drag on the waveform to select a part first.'),
        'keptSelection' => __('The short now runs over the selection.'),
        'previewUpdating' => __('Updating the preview…'),
        'fitted' => __(':count words moved onto the reciter\'s pauses.'),
        'fittedNone' => __('The words already sit on the reciter\'s pauses.'),
        'fitFailed' => __('The words could not be fitted to the voice.'),
        'shortName' => __('Short :n'),
        'thisIsShort' => __('This is short :n'),
        'shortRemoved' => __('Short removed.'),
        'leftoverTitle' => __('Short :n is not confirmed yet'),
        'lengthRange' => __('A short runs between :min and :max seconds.', ['min' => $config['minLength'], 'max' => $config['maxLength']]),
    ];
@endphp

<div class="se-host">
    <input type="file" id="se-upload" class="se-hidden-file" accept="image/jpeg,image/png,image/webp" wire:model="upload">

    <div class="se" wire:ignore
         x-data="shortEditor(@js($config), @js($i18n))"
         @keydown.window="onKey($event)"
         @click="releaseFocus($event)"
         @short-background-added.window="addBackground($event.detail.item)">

        {{-- Head: what is being edited, where it stands, and the way on --}}
        <header class="se-head">
            <a href="{{ route('admin.make.shorts', ['stage' => $clip->isDraft() ? 'make' : 'review']) }}" class="se-back" aria-label="{{ __('Back to shorts') }}">
                <i class="fas fa-arrow-right-long se-flip"></i>
            </a>
            <img src="{{ $tilawa->cover_url }}" alt="" class="se-head-cover">
            <div class="se-head-main">
                <strong class="se-head-title">{{ $tilawa->title_ar }}</strong>
                <span class="se-head-meta">
                    <span>{{ $tilawa->qari?->name }}</span>
                    <span x-show="tab === 'audio'">{{ \App\Livewire\Admin\Shorts::clock((float) $tilawa->duration) }}</span>
                </span>
            </div>

            @if($draftPosition !== null && $draftCount > 1)
                <nav class="se-drafts" aria-label="{{ __('Drafts') }}">
                    @if($previousDraft)
                        <a href="{{ route('admin.make.shorts.edit', $previousDraft) }}" class="se-icon-btn" aria-label="{{ __('Previous draft') }}"><i class="fas fa-chevron-right se-flip"></i></a>
                    @endif
                    <span>{{ __('Draft :n of :total', ['n' => $draftPosition, 'total' => $draftCount]) }}</span>
                    @if($nextDraft)
                        <a href="{{ route('admin.make.shorts.edit', $nextDraft) }}" class="se-icon-btn" aria-label="{{ __('Next draft') }}"><i class="fas fa-chevron-left se-flip"></i></a>
                    @endif
                </nav>
            @endif

            <span class="se-save" :class="'is-' + saveState" aria-live="polite">
                <i class="fas" :class="{ 'fa-check': saveState === 'saved', 'fa-circle-notch fa-spin': saveState === 'saving', 'fa-circle': saveState === 'dirty', 'fa-triangle-exclamation': saveState === 'error' }"></i>
                <span x-text="saveLabel()"></span>
            </span>

            <div class="se-head-actions">
                <button type="button" class="se-icon-btn" @click="undo()" :disabled="! history.length" aria-label="{{ __('Undo') }} (Ctrl+Z)" title="{{ __('Undo') }} (Ctrl+Z)"><i class="fas fa-rotate-left"></i></button>
                <button type="button" class="se-icon-btn" @click="redo()" :disabled="! future.length" aria-label="{{ __('Redo') }} (Ctrl+Shift+Z)" title="{{ __('Redo') }} (Ctrl+Shift+Z)"><i class="fas fa-rotate-right"></i></button>
                <button type="button" class="se-icon-btn" @click="shortcutsOpen = true" aria-label="{{ __('Keyboard shortcuts') }}" title="{{ __('Keyboard shortcuts') }} (?)"><i class="fas fa-keyboard"></i></button>
                @if($clip->isDraft())
                    <button type="button" class="se-btn se-btn-ghost se-danger" @click="confirmDiscard = true"><i class="fas fa-trash-can"></i> {{ __('Delete draft') }}</button>
                @endif
                @if($config['multi'])
                    <button type="button" class="se-btn se-btn-primary" x-show="picks.length" x-cloak @click="nextStep()" :disabled="stepping">
                        {{ __('Next step') }} <span class="se-count" x-text="picks.length"></span>
                        <i class="fas" :class="stepping ? 'fa-circle-notch fa-spin' : 'fa-arrow-left-long se-flip'"></i>
                    </button>
                @endif
                <button type="button" class="se-btn se-btn-primary" x-show="! picks.length" @click="make()" :disabled="making || ! config.editable || lengthState() !== 'ok'">
                    <i class="fas" :class="making ? 'fa-circle-notch fa-spin' : 'fa-wand-magic-sparkles'"></i>
                    {{ $clip->isDraft() ? __('Make the short') : __('Make it again') }}
                </button>
            </div>
        </header>

        <div class="se-body">
            {{-- Preview: the frame as it will be rendered --}}
            <section class="se-stage-col" aria-label="{{ __('Preview') }}">
                <div class="se-stage" x-ref="stage" :class="{ 'is-framing': tab === 'background', 'is-placing': tab === 'subtitles' }"
                     @pointerdown="stageDown($event)">
                    <div class="se-frame" x-ref="frame" :style="frameStyle()">
                        <img class="se-frame-bg" :src="backgroundUrl()" alt="" draggable="false" :style="'object-position:' + (look.focus[0] * 100) + '% ' + (look.focus[1] * 100) + '%'" x-show="backgroundUrl()">
                        <div class="se-frame-dim" :style="'opacity:' + look.dim"></div>
                        <div class="se-frame-vignette"></div>
                        <div class="se-frame-qari" x-show="look.show.qari && look.texts.qari" x-text="look.texts.qari"></div>
                        <div class="se-frame-surah" x-show="look.show.surah && look.texts.surah" x-text="look.texts.surah"></div>
                        <div class="se-frame-brand" x-show="look.show.brand && look.texts.brand" x-text="look.texts.brand"></div>
                        <div class="se-frame-ayah" x-ref="ayah" :class="'is-' + look.subtitle.mode" :style="ayahStyle()"></div>
                    </div>
                </div>

                <div class="se-transport">
                    <button type="button" class="se-play" @click="togglePlay()" :aria-label="playing ? @js(__('Pause')) : @js(__('Play'))" title="{{ __('Play or pause') }} (Space)">
                        <i class="fas" :class="waiting ? 'fa-circle-notch fa-spin' : (playing ? 'fa-pause' : 'fa-play')"></i>
                    </button>
                    <div class="se-transport-time">
                        <span class="se-time-now" x-ref="outTime">0:00.0</span>
                        <span class="se-time-total" x-text="'/ ' + clock(shortLength(), 1)"></span>
                    </div>
                    <span class="se-preview-state" x-show="previewLoading && ! waiting" x-cloak><i class="fas fa-circle-notch fa-spin"></i></span>
                    <button type="button" class="se-icon-btn se-push" @click="playShort()" aria-label="{{ __('Play the short from its start') }}" title="{{ __('Play the short from its start') }}"><i class="fas fa-backward-step"></i></button>
                </div>
                <input type="range" class="se-seek" x-ref="seek" min="0" :max="shortLength()" step="0.01" value="0" @input="seekOutput(Number($event.target.value))" aria-label="{{ __('Position in the short') }}">

                <div class="se-meter" :class="'is-' + lengthState()" x-show="tab === 'audio' || lengthState() !== 'ok'">
                    <div class="se-meter-bar"><span :style="'width:' + Math.min(100, shortLength() / config.maxLength * 100) + '%'"></span></div>
                    <div class="se-meter-text">
                        <strong x-text="shortLength().toFixed(1) + 's'"></strong>
                        <span x-text="lengthNote()"></span>
                    </div>
                </div>
            </section>

            {{-- Inspector --}}
            <section class="se-inspector">
                <nav class="se-tabs" role="tablist">
                    <button type="button" role="tab" :aria-selected="tab === 'audio'" @click="openTab('audio')" :class="tab === 'audio' && 'is-on'"><i class="fas fa-scissors"></i> {{ __('Audio') }}</button>
                    <button type="button" role="tab" :aria-selected="tab === 'background'" @click="openTab('background')" :class="tab === 'background' && 'is-on'"><i class="fas fa-image"></i> {{ __('Background') }}</button>
                    <button type="button" role="tab" :aria-selected="tab === 'text'" @click="openTab('text')" :class="tab === 'text' && 'is-on'"><i class="fas fa-font"></i> {{ __('Text') }}</button>
                    <button type="button" role="tab" :aria-selected="tab === 'subtitles'" @click="openTab('subtitles')" :class="tab === 'subtitles' && 'is-on'">
                        <i class="fas fa-closed-captioning"></i> {{ __('Subtitles') }}
                        <span class="se-dot" :class="'is-' + subtitleBadge()"></span>
                    </button>
                    <button type="button" role="tab" :aria-selected="tab === 'timing'" @click="openTab('timing')" :class="tab === 'timing' && 'is-on'"><i class="fas fa-stopwatch"></i> {{ __('Timing') }}</button>
                </nav>

                <div class="se-panel">
                    {{-- Audio --}}
                    <div x-show="tab === 'audio'" class="se-pane">
                        <div class="se-bounds">
                            <div class="se-bound">
                                <label for="se-in">{{ __('Starts at') }}</label>
                                <div class="se-time-field">
                                    <button type="button" @click="nudgeBound('in', -0.1)" aria-label="{{ __('Earlier') }}">−</button>
                                    <input id="se-in" type="text" inputmode="decimal" :value="clock(edit.in, 2)" @change="typeBound('in', $event.target.value)" @keydown.enter="$event.target.blur()">
                                    <button type="button" @click="nudgeBound('in', 0.1)" aria-label="{{ __('Later') }}">+</button>
                                </div>
                                <button type="button" class="se-link" @click="setBound('in', playhead)"><i class="fas fa-location-crosshairs"></i> {{ __('At the playhead') }} <kbd>I</kbd></button>
                            </div>
                            <div class="se-bound">
                                <label for="se-out">{{ __('Ends at') }}</label>
                                <div class="se-time-field">
                                    <button type="button" @click="nudgeBound('out', -0.1)" aria-label="{{ __('Earlier') }}">−</button>
                                    <input id="se-out" type="text" inputmode="decimal" :value="clock(edit.out, 2)" @change="typeBound('out', $event.target.value)" @keydown.enter="$event.target.blur()">
                                    <button type="button" @click="nudgeBound('out', 0.1)" aria-label="{{ __('Later') }}">+</button>
                                </div>
                                <button type="button" class="se-link" @click="setBound('out', playhead)"><i class="fas fa-location-crosshairs"></i> {{ __('At the playhead') }} <kbd>O</kbd></button>
                            </div>
                        </div>

                        <div class="se-block">
                            <div class="se-block-head">
                                <h3>{{ __('Pauses') }}</h3>
                                <span class="se-count" x-text="regionPauses().length"></span>
                            </div>
                            <div class="se-row">
                                <label class="se-slider">
                                    <span>{{ __('Keep of each pause') }}</span>
                                    <input type="range" min="0.1" max="1.2" step="0.05" x-model.number="pauseKeep">
                                    <output x-text="pauseKeep.toFixed(2) + 's'"></output>
                                </label>
                                <button type="button" class="se-btn se-btn-soft" @click="shortenPauses()" :disabled="! regionPauses().length">
                                    <i class="fas fa-compress"></i> {{ __('Shorten every pause') }}
                                </button>
                            </div>
                        </div>

                        <div class="se-block">
                            <div class="se-block-head">
                                <h3>{{ __('Cuts') }}</h3>
                                <span class="se-count" x-text="edit.cuts.length"></span>
                                <button type="button" class="se-link se-push" x-show="edit.cuts.length" @click="clearCuts()">{{ __('Remove all') }}</button>
                            </div>
                            <template x-if="! edit.cuts.length">
                                <p class="se-empty"><i class="fas fa-scissors"></i> {{ __('No cuts yet.') }} <kbd>X</kbd></p>
                            </template>
                            <ul class="se-cuts">
                                <template x-for="(cut, index) in edit.cuts" :key="cut[0] + '-' + cut[1]">
                                    <li :class="selectedCut === index && 'is-on'" @click="selectCut(index)">
                                        <span class="se-cut-n" x-text="index + 1"></span>
                                        <span class="se-cut-range" x-text="clock(cut[0], 1) + ' → ' + clock(cut[1], 1)"></span>
                                        <span class="se-cut-len" x-text="'−' + (cut[1] - cut[0]).toFixed(1) + 's'"></span>
                                        <button type="button" class="se-icon-btn" @click.stop="hearCut(index)" aria-label="{{ __('Listen around the cut') }}"><i class="fas fa-headphones"></i></button>
                                        <button type="button" class="se-icon-btn" @click.stop="removeCut(index)" aria-label="{{ __('Remove the cut') }}"><i class="fas fa-xmark"></i></button>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </div>

                    {{-- Background --}}
                    <div x-show="tab === 'background'" x-cloak class="se-pane">
                        <div class="se-themes" x-show="backgroundThemes().length > 1">
                            <button type="button" class="se-theme" @click="backgroundTheme = null" :class="backgroundTheme === null && 'is-on'" :aria-pressed="backgroundTheme === null">{{ __('All') }}</button>
                            <template x-for="theme in backgroundThemes()" :key="theme.value">
                                <button type="button" class="se-theme" @click="backgroundTheme = theme.value" :class="backgroundTheme === theme.value && 'is-on'" :aria-pressed="backgroundTheme === theme.value"
                                        :title="subtitles.theme === theme.value ? @js(__('Theme of these ayat')) : null">
                                    <i :class="theme.icon"></i>
                                    <span x-text="theme.label"></span>
                                    <i class="fas fa-circle-check" x-show="subtitles.theme === theme.value"></i>
                                </button>
                            </template>
                        </div>

                        <div class="se-bgs">
                            <label for="se-upload" class="se-bg se-bg-add" :class="uploading && 'is-busy'"
                                   x-on:livewire-upload-start.window="uploading = true"
                                   x-on:livewire-upload-finish.window="uploading = false"
                                   x-on:livewire-upload-error.window="uploading = false">
                                <i class="fas" :class="uploading ? 'fa-circle-notch fa-spin' : 'fa-plus'"></i>
                                <span>{{ __('Upload') }}</span>
                            </label>
                            <template x-for="item in shownBackgrounds()" :key="item.key">
                                <div class="se-bg" :class="look.background === item.key && 'is-on'">
                                    <button type="button" class="se-bg-pick" @click="pickBackground(item.key)" :aria-label="item.name" :aria-pressed="look.background === item.key">
                                        <img :src="item.url" alt="" loading="lazy">
                                    </button>
                                    <span class="se-bg-tag" x-show="item.kind === 'qari'"><i class="fas fa-user"></i></span>
                                    <button type="button" class="se-bg-remove" x-show="item.kind === 'upload'" @click="askRemoveBackground(item.key)" aria-label="{{ __('Remove photo') }}"><i class="fas fa-xmark"></i></button>
                                </div>
                            </template>
                        </div>

                        <div class="se-block">
                            <label class="se-slider">
                                <span>{{ __('Darkness') }}</span>
                                <input type="range" min="0" max="0.85" step="0.01" x-model.number="look.dim" @change="touchLook()">
                                <output x-text="Math.round(look.dim * 100) + '%'"></output>
                            </label>
                            <div class="se-row">
                                <span class="se-label"><i class="fas fa-up-down-left-right"></i> {{ __('Frame') }}</span>
                                <button type="button" class="se-btn se-btn-soft" @click="look.focus = [0.5, 0.5]; touchLook()"><i class="fas fa-crosshairs"></i> {{ __('Center the photo') }}</button>
                            </div>
                        </div>
                    </div>

                    {{-- Text --}}
                    <div x-show="tab === 'text'" x-cloak class="se-pane">
                        @foreach(['qari' => __('Qari'), 'surah' => __('Surah'), 'brand' => __('Site')] as $line => $label)
                            <div class="se-text-row" wire:key="se-text-{{ $line }}">
                                <label class="se-switch">
                                    <input type="checkbox" x-model="look.show.{{ $line }}" @change="touchLook()">
                                    <span class="se-switch-ui"></span>
                                    <span>{{ $label }}</span>
                                </label>
                                <input type="text" class="se-input" maxlength="80" dir="rtl" x-model="look.texts.{{ $line }}" @input.debounce.400ms="touchLook()" :disabled="! look.show.{{ $line }}" aria-label="{{ $label }}">
                            </div>
                        @endforeach
                    </div>

                    {{-- Subtitles --}}
                    <div x-show="tab === 'subtitles'" x-cloak class="se-pane">
                        <div class="se-subs-state" :class="'is-' + subtitles.state">
                            <template x-if="subtitles.state === 'working'">
                                <div class="se-subs-msg"><i class="fas fa-circle-notch fa-spin"></i> <span>{{ __('Listening to the recitation and timing every word…') }}</span> <span class="se-muted" x-text="elapsed()"></span></div>
                            </template>
                            <template x-if="subtitles.state === 'failed'">
                                <div class="se-subs-msg is-error"><i class="fas fa-circle-exclamation"></i> <span x-text="subtitles.error || @js(__('The words could not be timed.'))"></span></div>
                            </template>
                            <template x-if="subtitles.state !== 'working' && words.length && ! wordsCover()">
                                <div class="se-subs-msg is-warn"><i class="fas fa-triangle-exclamation"></i> <span>{{ __('Part of the short has no words yet. Time them again.') }}</span></div>
                            </template>
                            <div class="se-row">
                                <button type="button" class="se-btn" :class="words.length ? 'se-btn-soft' : 'se-btn-primary'" @click="generateSubtitles()" :disabled="subtitles.state === 'working' || lengthState() === 'long'">
                                    <i class="fas fa-wand-magic-sparkles"></i>
                                    <span x-text="words.length ? @js(__('Time the words again')) : @js(__('Time the words'))"></span>
                                </button>
                                <span class="se-muted" x-show="words.length" x-text="visibleWordCount() + ' ' + @js(__('words'))"></span>
                                <button type="button" class="se-btn se-btn-soft se-push" x-show="words.length" @click="tab = 'timing'"><i class="fas fa-stopwatch"></i> {{ __('Adjust the timing') }}</button>
                            </div>
                        </div>

                        <div class="se-block">
                            <div class="se-seg" role="radiogroup" aria-label="{{ __('How words appear') }}">
                                <button type="button" role="radio" :aria-checked="look.subtitle.mode === 'reveal'" :class="look.subtitle.mode === 'reveal' && 'is-on'" @click="look.subtitle.mode = 'reveal'; touchLook()">{{ __('Word by word') }}</button>
                                <button type="button" role="radio" :aria-checked="look.subtitle.mode === 'karaoke'" :class="look.subtitle.mode === 'karaoke' && 'is-on'" @click="look.subtitle.mode = 'karaoke'; touchLook()">{{ __('Highlight') }}</button>
                                <button type="button" role="radio" :aria-checked="look.subtitle.mode === 'single'" :class="look.subtitle.mode === 'single' && 'is-on'" @click="look.subtitle.mode = 'single'; touchLook()">{{ __('One word') }}</button>
                            </div>
                            <label class="se-slider">
                                <span>{{ __('Size') }}</span>
                                <input type="range" min="60" max="160" step="5" x-model.number="look.subtitle.size" @change="touchLook()">
                                <output x-text="look.subtitle.size + '%'"></output>
                            </label>
                            <label class="se-slider">
                                <span>{{ __('Height') }}</span>
                                <input type="range" min="0.25" max="0.85" step="0.01" x-model.number="look.subtitle.y" @change="touchLook()">
                                <output x-text="Math.round(look.subtitle.y * 100) + '%'"></output>
                            </label>
                            <label class="se-slider">
                                <span>{{ __('Show words early') }}</span>
                                <input type="range" min="0" max="0.8" step="0.05" x-model.number="look.subtitle.lead" @change="touchLook()">
                                <output x-text="Number(look.subtitle.lead).toFixed(2) + 's'"></output>
                            </label>
                            <div class="se-row">
                                <span class="se-label">{{ __('Words per line') }}</span>
                                <div class="se-stepper">
                                    <button type="button" @click="look.subtitle.per_line = Math.max(1, look.subtitle.per_line - 1); touchLook()" aria-label="{{ __('Fewer') }}">−</button>
                                    <span x-text="look.subtitle.per_line"></span>
                                    <button type="button" @click="look.subtitle.per_line = Math.min(10, look.subtitle.per_line + 1); touchLook()" aria-label="{{ __('More') }}">+</button>
                                </div>
                                <span class="se-label se-push">{{ __('Colour') }}</span>
                                <div class="se-swatches">
                                    <template x-for="color in config.colors" :key="color">
                                        <button type="button" class="se-swatch" :style="'background:' + color" :class="look.subtitle.color === color && 'is-on'" @click="look.subtitle.color = color; touchLook()" :aria-label="color"></button>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <div class="se-block" x-show="words.length">
                            <div class="se-block-head">
                                <h3>{{ __('Lines') }}</h3>
                                <label class="se-switch se-push" x-show="picked()">
                                    <input type="checkbox" :checked="picked()?.br" @change="toggleBreak()">
                                    <span class="se-switch-ui"></span>
                                    <span>{{ __('New line after') }}</span>
                                    <span class="se-switch-word" dir="rtl" x-text="shown(picked()?.text)"></span>
                                </label>
                            </div>
                            <ol class="se-lines" dir="rtl">
                                <template x-for="(line, lineIndex) in wordLines()" :key="lineIndex + ':' + line.ids[0]">
                                    <li :class="currentLine === lineIndex && 'is-on'">
                                        <span class="se-line-time" x-text="clock(line.start, 1)"></span>
                                        <span class="se-line-words">
                                            <template x-for="id in line.ids" :key="id">
                                                <button type="button" class="se-word" :class="{ 'is-now': pickedWord === id }" @click="pickWord(id)" x-text="shown(words[id]?.text)"></button>
                                            </template>
                                        </span>
                                        <button type="button" class="se-icon-btn" @click="removeLine(line.ids)" aria-label="{{ __('Remove the line') }}"><i class="fas fa-xmark"></i></button>
                                    </li>
                                </template>
                            </ol>
                        </div>
                    </div>

                    {{-- Timing: listen, pause where a word starts, set it there, go on --}}
                    <div x-show="tab === 'timing'" x-cloak class="se-pane">
                        <div class="se-subs-state" x-show="! words.length">
                            <p class="se-empty"><i class="fas fa-stopwatch"></i> {{ __('Time the words first, then fine-tune them here.') }}</p>
                            <div class="se-row">
                                <button type="button" class="se-btn se-btn-primary" @click="generateSubtitles()" :disabled="subtitles.state === 'working' || lengthState() === 'long'">
                                    <i class="fas" :class="subtitles.state === 'working' ? 'fa-circle-notch fa-spin' : 'fa-wand-magic-sparkles'"></i> {{ __('Time the words') }}
                                </button>
                            </div>
                        </div>

                        <div class="se-timer" x-show="words.length">
                            <div class="se-aim" dir="rtl" role="group" aria-label="{{ __('The word to set') }}">
                                <template x-for="(id, slot) in aimWords()" :key="slot">
                                    <button type="button" :class="slot === 2 && 'is-on'" :disabled="id === null" :aria-pressed="slot === 2" @click="aim(id)" x-text="id === null ? '' : shown(words[id]?.text)"></button>
                                </template>
                            </div>

                            <div class="se-tape" dir="ltr" x-ref="tape" role="group" aria-label="{{ __('The sound of the short') }}" @pointerdown="tapeDown($event)">
                                <canvas x-ref="tapeCanvas"></canvas>
                                <div class="se-tape-lane" x-ref="tapeLane">
                                    <template x-for="word in tapeWords()" :key="word.id">
                                        <div class="se-tape-word" :class="{ 'is-aim': pickedWord === word.id, 'is-set': words[word.id]?.ok }" :style="tapeStyle(word)">
                                            <span class="se-tape-text" dir="rtl" x-text="word.text"></span>
                                            <span class="se-tape-flag" @pointerdown.stop="flagDown($event, word.id)"></span>
                                        </div>
                                    </template>
                                </div>
                                <div class="se-tape-line"><span x-ref="tapeTime">0:00.00</span></div>
                                <div class="se-wave-state" x-show="previewLoading"><i class="fas fa-circle-notch fa-spin"></i></div>
                            </div>

                            <div class="se-deck" dir="ltr">
                                <button type="button" class="se-nudge" @click="nudge(-0.1)" aria-label="{{ __('Earlier') }}" title="{{ __('Earlier') }} (←)"><i class="fas fa-chevron-left"></i> 0.1</button>
                                <button type="button" class="se-deck-btn is-play" @click="togglePlay()">
                                    <i class="fas" :class="waiting ? 'fa-circle-notch fa-spin' : (playing ? 'fa-pause' : 'fa-play')"></i>
                                    <span dir="auto" x-text="playing ? @js(__('Pause')) : @js(__('Play'))"></span>
                                    <kbd>Space</kbd>
                                </button>
                                <button type="button" class="se-deck-btn is-mark" @click="markStart()">
                                    <i class="fas fa-check"></i>
                                    <span dir="auto">{{ __('The word starts here') }}</span>
                                    <kbd>Enter</kbd>
                                </button>
                                <button type="button" class="se-nudge" @click="nudge(0.1)" aria-label="{{ __('Later') }}" title="{{ __('Later') }} (→)">0.1 <i class="fas fa-chevron-right"></i></button>
                            </div>

                            <div class="se-script" dir="rtl" role="group" aria-label="{{ __('Words') }}">
                                <template x-for="id in wordOrder()" :key="id">
                                    <button type="button" class="se-word" :class="{ 'is-now': pickedWord === id, 'is-set': words[id]?.ok }" @click="hearWord(id)" x-text="shown(words[id]?.text)"></button>
                                </template>
                            </div>

                            <div class="se-row">
                                <div class="se-speed">
                                    <span class="se-label">{{ __('Speed') }}</span>
                                    <div class="se-seg" role="radiogroup" aria-label="{{ __('Speed') }}">
                                        <template x-for="speed in [0.5, 0.75, 1]" :key="speed">
                                            <button type="button" role="radio" :aria-checked="rate === speed" :class="rate === speed && 'is-on'" @click="setRate(speed)" x-text="speed + '×'"></button>
                                        </template>
                                    </div>
                                </div>
                                <button type="button" class="se-link se-push" @click="moreTiming = ! moreTiming" :aria-expanded="moreTiming">
                                    {{ __('More options') }} <i class="fas" :class="moreTiming ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
                                </button>
                            </div>

                            <div class="se-row se-timer-more" x-show="moreTiming" x-cloak>
                                <button type="button" class="se-btn se-btn-soft" @click="fitWords()" :disabled="fitting || subtitles.state === 'working'">
                                    <i class="fas" :class="fitting ? 'fa-circle-notch fa-spin' : 'fa-wave-square'"></i> {{ __('Fit to the voice') }}
                                </button>
                                <span class="se-label se-push">{{ __('Move every word') }}</span>
                                <div class="se-stepper">
                                    <button type="button" @click="shiftWords(-0.1)">−0.1s</button>
                                    <button type="button" @click="shiftWords(0.1)">+0.1s</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        @if($config['multi'])
            {{-- The shorts picked so far, and the way on to editing them --}}
            <div class="se-picks" x-show="tab === 'audio'" role="group" aria-label="{{ __('Shorts picked') }}">
                <template x-for="(pick, index) in picks" :key="index">
                    <div class="se-pick" :class="{ 'is-on': pickAt === index, 'is-bad': ! pickFits(index) }">
                        <button type="button" class="se-pick-open" @click="openPick(index)" :aria-pressed="pickAt === index">
                            <strong x-text="numbered(i18n.shortName, index + 1)"></strong>
                            <span dir="ltr" x-text="clock(pickNow(index).in, 0) + ' · ' + pickLength(index).toFixed(1) + 's'"></span>
                        </button>
                        <button type="button" class="se-icon-btn" @click="removePick(index)" aria-label="{{ __('Remove the short') }}" title="{{ __('Remove the short') }}"><i class="fas fa-xmark"></i></button>
                    </div>
                </template>
                <button type="button" class="se-btn se-btn-gold" x-show="pickAt === null" @click="confirmPick()" :disabled="lengthState() !== 'ok' || picks.length >= config.maxPicks">
                    <i class="fas fa-check"></i> <span x-text="numbered(i18n.thisIsShort, picks.length + 1)"></span> <kbd>N</kbd>
                </button>
                <button type="button" class="se-btn se-btn-soft" x-show="pickAt !== null" x-cloak @click="pickAnother()">
                    <i class="fas fa-plus"></i> {{ __('Pick another short') }} <kbd>N</kbd>
                </button>
                <button type="button" class="se-btn se-btn-primary se-push" @click="nextStep()" :disabled="stepping">
                    {{ __('Next step') }} <span class="se-count" x-show="picks.length" x-text="picks.length"></span>
                    <i class="fas" :class="stepping ? 'fa-circle-notch fa-spin' : 'fa-arrow-left-long se-flip'"></i>
                </button>
            </div>
        @endif

        {{-- The whole recitation, only while the short is chosen from it --}}
        <section class="se-timeline" x-show="tab === 'audio'" dir="ltr" aria-label="{{ __('Timeline') }}">
            <div class="se-tools">
                <button type="button" class="se-tool" @click="togglePlay()" :aria-label="playing ? @js(__('Pause')) : @js(__('Play'))" title="Space"><i class="fas" :class="playing ? 'fa-pause' : 'fa-play'"></i></button>
                <button type="button" class="se-tool" @click="seek(edit.in); fitRegion(false)" aria-label="{{ __('To the start of the short') }}" title="Home"><i class="fas fa-backward-step"></i></button>
                <span class="se-clock" x-ref="srcTime">0:00.0</span>
                <span class="se-sep"></span>
                <button type="button" class="se-tool se-tool-text" @click="setBound('in', playhead)" title="I"><i class="fas fa-arrow-right-to-bracket"></i> {{ __('Start') }}</button>
                <button type="button" class="se-tool se-tool-text" @click="setBound('out', playhead)" title="O"><i class="fas fa-arrow-right-from-bracket"></i> {{ __('End') }}</button>
                <button type="button" class="se-tool se-tool-text" :class="cutMark !== null && 'is-armed'" @click="cutKey()" title="X"><i class="fas fa-scissors"></i> {{ __('Cut') }}</button>
                <span class="se-sep"></span>
                <label class="se-snap" title="{{ __('Snap to pauses') }}">
                    <input type="checkbox" x-model="snap">
                    <i class="fas fa-magnet"></i>
                </label>
                <div class="se-zoom">
                    <button type="button" class="se-tool" @click="zoomBy(1.6)" aria-label="{{ __('Zoom out') }}" title="−"><i class="fas fa-magnifying-glass-minus"></i></button>
                    <button type="button" class="se-tool se-tool-text" @click="fitRegion()" title="F">{{ __('The short') }}</button>
                    <button type="button" class="se-tool se-tool-text" @click="fitAll()" title="Shift+F">{{ __('All') }}</button>
                    <button type="button" class="se-tool" @click="zoomBy(1 / 1.6)" aria-label="{{ __('Zoom in') }}" title="+"><i class="fas fa-magnifying-glass-plus"></i></button>
                </div>
            </div>

            <div class="se-overview" x-ref="overview" @pointerdown="overviewDown($event)">
                <canvas x-ref="overviewCanvas"></canvas>
                <template x-for="pick in otherPicks()" :key="'o' + pick.index">
                    <div class="se-ov-taken" :style="overviewStyle(pick.in, pick.out)"></div>
                </template>
                <div class="se-ov-region" :style="overviewStyle(edit.in, edit.out)"></div>
                <div class="se-ov-view" :style="overviewStyle(view.start, view.end)"></div>
                <div class="se-ov-head" x-ref="overviewHead"></div>
            </div>

            <div class="se-track" x-ref="track"
                 @pointerdown="trackDown($event)" @pointermove="trackHover($event)" @pointerleave="hoverTime = null"
                 @wheel.prevent="onWheel($event)" @dblclick="trackDouble($event)">
                <canvas x-ref="wave"></canvas>

                <div class="se-outside" :style="spanStyle(view.start, edit.in)"></div>
                <div class="se-outside" :style="spanStyle(edit.out, view.end)"></div>

                <template x-for="pick in otherPicks()" :key="'s' + pick.index">
                    <div class="se-taken" :style="spanStyle(pick.in, pick.out)">
                        <button type="button" @pointerdown.stop @click.stop="openPick(pick.index)" x-text="pick.index + 1" :aria-label="numbered(i18n.shortName, pick.index + 1)" :title="numbered(i18n.shortName, pick.index + 1)"></button>
                    </div>
                </template>

                <template x-for="(pause, index) in visiblePauses()" :key="'p' + pause[0]">
                    <button type="button" class="se-pause" :style="spanStyle(pause[0], pause[1])" @pointerdown.stop @click.stop="cutPause(pause)" :title="@js(__('Shorten this pause'))"></button>
                </template>

                <template x-for="(cut, index) in edit.cuts" :key="'c' + cut[0] + '-' + cut[1]">
                    <div class="se-cut" :class="selectedCut === index && 'is-on'" :style="spanStyle(cut[0], cut[1])" @pointerdown.stop="cutDown($event, index)">
                        <span class="se-cut-edge is-start" @pointerdown.stop="dragStart($event, 'cut-start', index)"></span>
                        <span class="se-cut-edge is-end" @pointerdown.stop="dragStart($event, 'cut-end', index)"></span>
                        <button type="button" class="se-cut-x" @pointerdown.stop @click.stop="removeCut(index)" aria-label="{{ __('Remove the cut') }}"><i class="fas fa-xmark"></i></button>
                    </div>
                </template>

                <div class="se-region" :style="spanStyle(edit.in, edit.out)">
                    <span class="se-handle is-in" @pointerdown.stop="dragStart($event, 'in')"><i class="fas fa-grip-lines-vertical"></i></span>
                    <span class="se-handle is-out" @pointerdown.stop="dragStart($event, 'out')"><i class="fas fa-grip-lines-vertical"></i></span>
                </div>

                <div class="se-selection" x-show="selection" :style="selection ? spanStyle(selection.from, selection.to) : ''">
                    <div class="se-selection-bar" @pointerdown.stop>
                        <button type="button" @click="cutSelection()"><i class="fas fa-scissors"></i> {{ __('Cut') }} <kbd>X</kbd></button>
                        <button type="button" @click="keepSelection()"><i class="fas fa-crop-simple"></i> {{ __('Use as the short') }} <kbd>S</kbd></button>
                        <button type="button" @click="playSelection()"><i class="fas fa-play"></i> <kbd>P</kbd></button>
                    </div>
                </div>

                <div class="se-mark" x-show="cutMark !== null" :style="cutMark !== null ? 'left:' + pct(cutMark) + '%' : ''"></div>
                <div class="se-hover" x-show="hoverTime !== null" :style="hoverTime !== null ? 'left:' + pct(hoverTime) + '%' : ''"><span x-text="hoverTime !== null ? clock(hoverTime, 2) : ''"></span></div>
                <div class="se-head-line" x-ref="playheadLine"></div>

                <div class="se-wave-state" x-show="! peaksReady">
                    <span x-show="! peaksFailed"><i class="fas fa-circle-notch fa-spin"></i> <span x-text="i18n.loadingWave"></span></span>
                    <span x-show="peaksFailed"><i class="fas fa-triangle-exclamation"></i> <span x-text="i18n.waveFailed"></span></span>
                </div>
            </div>

            <div class="se-words" x-ref="wordsLane" x-show="words.length" @wheel.prevent="onWheel($event)">
                <template x-for="chip in visibleWordChips()" :key="'w' + chip.id">
                    <div class="se-chip" :class="{ 'is-now': currentWordId === chip.id, 'is-cut': chip.cut, 'is-br': words[chip.id].br }" :style="spanStyle(chip.start, chip.end)" @click="seek(chip.start)">
                        <span class="se-chip-text" dir="rtl" x-text="shown(words[chip.id].text)"></span>
                    </div>
                </template>
            </div>
        </section>

        @if($config['multi'])
            {{-- Confirm: a stretch was chosen for another short but not confirmed --}}
            <template x-teleport="body">
                <div class="modal-backdrop se-modal" x-show="confirmLeftover" x-cloak x-transition.opacity @keydown.escape.window="confirmLeftover = false" @click.self="confirmLeftover = false">
                    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="se-leftover-title">
                        <h3 class="modal-title" id="se-leftover-title" x-text="numbered(i18n.leftoverTitle, picks.length + 1)"></h3>
                        <p>{{ __('You chose a part of the recitation for it. Add it to the shorts you picked?') }}</p>
                        <div class="modal-actions">
                            <button type="button" class="btn btn-ghost" @click="editPicks()">{{ __('Leave it out') }}</button>
                            <button type="button" class="btn btn-primary" @click="editPicks(true)">{{ __('Add it') }}</button>
                        </div>
                    </div>
                </div>
            </template>
        @endif

        {{-- Confirm: delete the draft --}}
        <template x-teleport="body">
            <div class="modal-backdrop se-modal" x-show="confirmDiscard" x-cloak x-transition.opacity @keydown.escape.window="confirmDiscard = false" @click.self="confirmDiscard = false">
                <div class="modal" role="dialog" aria-modal="true" aria-labelledby="se-discard-title">
                    <h3 class="modal-title" id="se-discard-title">{{ __('Delete this draft?') }}</h3>
                    <p>{{ __('The cut, the look and the timed words of this draft are lost.') }}</p>
                    <div class="modal-actions">
                        <button type="button" class="btn btn-ghost" @click="confirmDiscard = false">{{ __('Keep it') }}</button>
                        <button type="button" class="btn btn-danger" @click="confirmDiscard = false; discardDraft()">{{ __('Delete draft') }}</button>
                    </div>
                </div>
            </div>
        </template>

        {{-- Confirm: remove an uploaded photo --}}
        <template x-teleport="body">
            <div class="modal-backdrop se-modal" x-show="removingBackground" x-cloak x-transition.opacity @keydown.escape.window="removingBackground = null" @click.self="removingBackground = null">
                <div class="modal" role="dialog" aria-modal="true" aria-labelledby="se-photo-title">
                    <h3 class="modal-title" id="se-photo-title">{{ __('Remove this photo?') }}</h3>
                    <p>{{ __('Shorts already made with it keep it. New shorts cannot pick it any more.') }}</p>
                    <div class="modal-actions">
                        <button type="button" class="btn btn-ghost" @click="removingBackground = null">{{ __('Keep it') }}</button>
                        <button type="button" class="btn btn-danger" @click="removeBackground()">{{ __('Remove photo') }}</button>
                    </div>
                </div>
            </div>
        </template>

        {{-- Keyboard shortcuts --}}
        <template x-teleport="body">
            <div class="modal-backdrop se-modal" x-show="shortcutsOpen" x-cloak x-transition.opacity @keydown.escape.window="shortcutsOpen = false" @click.self="shortcutsOpen = false">
                <div class="modal se-keys" role="dialog" aria-modal="true" aria-labelledby="se-keys-title">
                    <h3 class="modal-title" id="se-keys-title">{{ __('Keyboard shortcuts') }}</h3>
                    <dl>
                        <dt><kbd>Space</kbd></dt><dd>{{ __('Play or pause') }}</dd>
                        <dt><kbd>←</kbd> <kbd>→</kbd></dt><dd>{{ __('Move the playhead (Shift: one second, Alt: a frame)') }}</dd>
                        <dt><kbd>Home</kbd> <kbd>End</kbd></dt><dd>{{ __('Go to the start or end of the short') }}</dd>
                        <dt><kbd>Ctrl+Z</kbd> <kbd>Ctrl+Shift+Z</kbd></dt><dd>{{ __('Undo or redo') }}</dd>
                    </dl>
                    <h4>{{ __('Timing') }}</h4>
                    <dl>
                        <dt><kbd>Enter</kbd></dt><dd>{{ __('The word starts here') }}</dd>
                        <dt><kbd>,</kbd> <kbd>.</kbd></dt><dd>{{ __('Choose the previous or next word') }}</dd>
                    </dl>
                    <h4>{{ __('Audio') }}</h4>
                    <dl>
                        <dt><kbd>Enter</kbd></dt><dd>{{ __('Play the short from its start') }}</dd>
                        <dt><kbd>I</kbd> <kbd>O</kbd></dt><dd>{{ __('Start or end the short at the playhead') }}</dd>
                        <dt><kbd>X</kbd></dt><dd>{{ __('Cut the selection, or mark a cut at the playhead') }}</dd>
                        <dt><kbd>S</kbd></dt><dd>{{ __('Use the selection as the short') }}</dd>
                        <dt><kbd>P</kbd></dt><dd>{{ __('Play the selection') }}</dd>
                        @if($config['multi'])
                            <dt><kbd>N</kbd></dt><dd>{{ __('Confirm the short and pick another') }}</dd>
                        @endif
                        <dt><kbd>Delete</kbd></dt><dd>{{ __('Remove the chosen cut') }}</dd>
                        <dt><kbd>+</kbd> <kbd>−</kbd> <kbd>F</kbd></dt><dd>{{ __('Zoom in, out, or onto the short (Shift+F: everything)') }}</dd>
                        <dt><kbd>Ctrl</kbd> + {{ __('wheel') }}</dt><dd>{{ __('Zoom around the pointer') }}</dd>
                    </dl>
                    <div class="modal-actions">
                        <button type="button" class="btn btn-primary" @click="shortcutsOpen = false">{{ __('Close') }}</button>
                    </div>
                </div>
            </div>
        </template>
    </div>
</div>
