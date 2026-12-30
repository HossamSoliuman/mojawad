<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() == 'ar' ? 'rtl' : 'ltr' }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="color-scheme" content="dark">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @unless(auth()->user()?->hasAnyRole(['admin', 'creator']))
        <meta name="visit-endpoint" content="{{ route('api.visit', absolute: false) }}">
    @endunless
    <title>@yield('title', 'Mojawad') — {{ __('Qur\'an Recitations') }}</title>
    <meta name="description" content="@yield('meta_desc', __('Premium Tajweed recitations.'))">
    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:site_name" content="Mojawad">
    <meta property="og:title" content="@yield('title', 'Mojawad') — {{ __('Qur\'an Recitations') }}">
    <meta property="og:description" content="@yield('meta_desc', __('Premium Tajweed recitations.'))">
    <meta property="og:image" content="@yield('og_image', asset('app-icon-1024.png'))">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#191414">
    <link rel="icon" href="{{ asset('icon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('app-icon-1024.png') }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>

<body>
    <div class="bg-dots"></div>

    {{-- FLOATING GLASS ISLAND NAV --}}
    <nav class="nav-island z1" x-data="navIsland()" :class="search && 'searching'" @click.outside="closeAll()"
        @open-global-search.window="openSearch()">

        <a href="{{ route('home') }}" wire:navigate
            class="ni-brand {{ request()->routeIs('home') ? 'active' : '' }}" title="{{ __('Home') }}">
            <x-brand.mark :size="22" />
            <span class="ni-brand-name">Mojawad</span>
        </a>

        <div class="ni-links">
            <a href="{{ route('qaris.index') }}" wire:navigate
                class="ni-link {{ request()->routeIs('qaris.*') ? 'active' : '' }}" title="{{ __('Qaris') }}"
                aria-label="{{ __('Qaris') }}" @if(request()->routeIs('qaris.*')) aria-current="page" @endif>
                <i class="fas fa-microphone-lines"></i><span>{{ __('Qaris') }}</span>
            </a>
            <a href="{{ route('collections.index') }}" wire:navigate
                class="ni-link {{ request()->routeIs('collections.*') ? 'active' : '' }}" title="{{ __('Collections') }}"
                aria-label="{{ __('Collections') }}" @if(request()->routeIs('collections.*')) aria-current="page" @endif>
                <i class="fas fa-layer-group"></i><span>{{ __('Collections') }}</span>
            </a>
            <a href="{{ route('likes') }}" wire:navigate
                class="ni-link {{ request()->routeIs('likes', 'saved') ? 'active' : '' }}" title="{{ __('Library') }}"
                aria-label="{{ __('Library') }}" @if(request()->routeIs('likes', 'saved')) aria-current="page" @endif>
                <i class="fas fa-heart"></i><span>{{ __('Library') }}</span>
            </a>
        </div>

        {{-- GLOBAL SEARCH --}}
        <div class="ni-search">
            <input x-ref="sq" type="text" class="ni-search-input" x-model="q"
                @input.debounce.300ms="go()" @keydown.escape="closeSearch()"
                @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
                @keydown.enter.prevent="onEnter()"
                role="combobox" aria-autocomplete="list" aria-controls="ni-search-listbox"
                :aria-expanded="(search && (hasResults || showRecent)).toString()"
                :aria-activedescendant="activeIndex >= 0 ? 'ni-opt-' + activeIndex : null"
                placeholder="{{ __('Search qaris & tilawat…') }}" aria-label="{{ __('Search') }}">
            <button type="button" class="ni-icon-btn ni-search-trigger" @click="openSearch()"
                title="{{ __('Search') }}" aria-label="{{ __('Search') }}">
                <i class="fas fa-magnifying-glass"></i>
            </button>
            <button type="button" class="ni-search-close" x-show="search" style="display:none"
                @click="closeSearch()" aria-label="{{ __('Close') }}">
                <i class="fas fa-xmark"></i>
            </button>

            {{-- Recent searches (shown when the box is empty) --}}
            <div class="ni-search-results" x-show="showRecent" x-transition.opacity style="display:none">
                <div class="search-sec-hd" style="display:flex;align-items:center;justify-content:space-between">
                    <span><i class="fas fa-clock-rotate-left"></i> {{ __('Recent searches') }}</span>
                    <button type="button" class="ni-search-clear-recent" @click="clearRecent()">{{ __('Clear') }}</button>
                </div>
                <template x-for="term in recent" :key="term">
                    <a href="#" class="search-item" @click.prevent="useRecent(term)">
                        <i class="fas fa-magnifying-glass" style="width:30px;text-align:center;color:var(--text2)"></i>
                        <span x-text="term"></span>
                    </a>
                </template>
            </div>

            <div class="ni-search-results" id="ni-search-listbox" role="listbox"
                x-show="search && q.trim().length >= 2" x-transition.opacity style="display:none">
                <template x-if="results.surahs.length">
                    <div>
                        <div class="search-sec-hd">{{ __('Surahs') }}</div>
                        <template x-for="(r, i) in results.surahs" :key="'s' + r.number">
                            <a class="search-item" :id="'ni-opt-' + i" role="option"
                                :aria-selected="(activeIndex === i).toString()"
                                :class="activeIndex === i && 'active'"
                                :href="r.url" @click.prevent="goTo(r.url)" @mouseenter="activeIndex = i">
                                <span class="search-surah-num" x-text="r.number"></span>
                                <span style="min-width:0">
                                    <span style="display:block" x-text="r.name"></span>
                                    <span class="gold" style="font-size:.72rem"><span x-text="r.count"></span> {{ __('tilawat') }}</span>
                                </span>
                            </a>
                        </template>
                    </div>
                </template>
                <template x-if="results.qaris.length">
                    <div>
                        <div class="search-sec-hd">{{ __('Qaris') }}</div>
                        <template x-for="(r, i) in results.qaris" :key="'q' + r.id">
                            <a class="search-item" :id="'ni-opt-' + (qOffset + i)" role="option"
                                :aria-selected="(activeIndex === qOffset + i).toString()"
                                :class="activeIndex === qOffset + i && 'active'"
                                :href="r.url" @click.prevent="goTo(r.url)" @mouseenter="activeIndex = qOffset + i">
                                <img :src="r.image" class="avatar" width="30" height="30" alt="">
                                <span x-text="r.name"></span>
                            </a>
                        </template>
                    </div>
                </template>
                <template x-if="results.tilawat.length">
                    <div>
                        <div class="search-sec-hd">{{ __('Tilawat') }}</div>
                        <template x-for="(r, i) in results.tilawat" :key="'t' + r.id">
                            <a class="search-item" :id="'ni-opt-' + (tOffset + i)" role="option"
                                :aria-selected="(activeIndex === tOffset + i).toString()"
                                :class="activeIndex === tOffset + i && 'active'"
                                :href="r.url" @click.prevent="goTo(r.url)"
                                @mouseenter="activeIndex = tOffset + i">
                                <img :src="r.cover" width="30" height="30" style="border-radius:6px;object-fit:cover" alt="">
                                <span style="min-width:0">
                                    <span style="display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis" x-text="r.title"></span>
                                    <span class="gold" style="font-size:.72rem" x-text="r.qari"></span>
                                </span>
                            </a>
                        </template>
                    </div>
                </template>
                <div x-show="!busy && failed" class="search-sec-hd" style="padding:.8rem" role="status">
                    <i class="fas fa-circle-exclamation"></i> {{ __('Search is unavailable right now. Try again.') }}
                </div>
                <div x-show="!busy && !failed && !hasResults" class="search-sec-hd" style="padding:.8rem" role="status">
                    {{ __('No results found.') }}
                </div>
                <div x-show="busy" style="text-align:center;padding:.6rem">
                    <i class="fas fa-circle-notch fa-spin gold"></i>
                </div>
            </div>
        </div>

        <div class="ni-actions">
            {{-- USER --}}
            @auth
                @if (auth()->user()->hasRole('creator') && ! auth()->user()->hasRole('admin'))
                    <a href="{{ route('admin.dashboard') }}" class="ni-icon-btn" title="{{ __('Dashboard') }}"
                        aria-label="{{ __('Dashboard') }}"><i class="fas fa-gauge"></i></a>
                @endif
                <a href="{{ route('profile') }}" wire:navigate class="ni-avatar-btn"
                    title="{{ auth()->user()->name }}">
                    @if (auth()->user()->avatar)
                        <img src="{{ auth()->user()->avatar_url }}" class="avatar" width="30" height="30" alt="">
                    @else
                        <span class="avatar ni-avatar-icon"><i class="fas fa-user"></i></span>
                    @endif
                </a>
            @else
                <a href="{{ route('login') }}" class="ni-icon-btn" title="{{ __('Login') }}"
                    aria-label="{{ __('Login') }}"><i class="fas fa-arrow-right-to-bracket flip-rtl"></i></a>
                <a href="{{ route('register') }}" class="ni-join">{{ __('Join') }}</a>
            @endauth
        </div>
    </nav>

    <main class="z1 @if (!request()->routeIs('home') || session('success') || session('error')) main-nav-pad @endif">
        {{-- FLASH — lives inside <main> so the fixed nav island never covers it --}}
        @if (session('success') || session('error'))
            <div class="wrap" style="padding-top:.85rem">
                @if (session('success'))
                    <div class="alert alert-success"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
                @endif
                @if (session('error'))
                    <div class="alert alert-error"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
                @endif
            </div>
        @endif
        @yield('content')

        <footer class="site-foot">
            <div class="wrap site-foot-in">
                <a href="{{ route('home') }}" wire:navigate class="site-foot-brand">
                    <x-brand.mark :size="18" /> <span>Mojawad</span> <span class="site-foot-year">© {{ now()->year }}</span>
                </a>
                <a href="{{ route('privacy') }}" wire:navigate class="site-foot-link">{{ __('Privacy policy') }}</a>
            </div>
        </footer>
    </main>

    {{-- AUDIO PLAYER — persisted across wire:navigate so audio never stops --}}
    @persist('player')
    <div class="player-bar hidden z1" id="playerBar" x-data="audioPlayer()" @keydown.escape.window="closeTopLayer()">
        <audio id="audioEl" preload="metadata"></audio>
        <div class="p-info">
            <div class="p-info-tap" @click="expandPlayer()" @keydown.enter.prevent="expandPlayer()"
                :role="compact ? 'button' : null" :tabindex="compact ? 0 : null"
                :aria-label="compact ? '{{ __('Now playing') }}' : null">
                <img class="p-cover" id="pCover" src="" alt="">
                <div style="min-width:0">
                    <div class="p-title" id="pTitle"></div>
                    <div class="p-qari" id="pQari"></div>
                </div>
            </div>
            <button class="p-btn p-like" :class="liked ? 'liked' : ''" @click.stop="toggleLike()" x-show="currentId"
                :title="liked ? '{{ __('Liked') }}' : '{{ __('Like') }}'" :aria-label="liked ? '{{ __('Liked') }}' : '{{ __('Like') }}'"
                :aria-pressed="liked.toString()">
                <i :class="(liked ? 'fas' : 'far') + ' fa-heart' + (likePop ? ' like-pop' : '')"></i>
            </button>
        </div>
        <div class="p-controls">
            <button class="p-btn p-mode" :class="repeat !== 'off' && 'liked'" @click="cycleRepeat()"
                :title="modeLabel()" :aria-label="modeLabel()">
                <i class="fas" :class="repeat === 'shuffle' ? 'fa-shuffle' : 'fa-repeat'"></i><sup x-show="repeat === 'one'" style="font-size:.55rem">1</sup>
            </button>
            <button class="p-btn" @click="prev()" :disabled="!hasPrev() && cur <= 3"
                title="{{ __('Previous') }}" aria-label="{{ __('Previous') }}"><i class="fas fa-backward-step flip-rtl"></i></button>
            <button class="p-btn play" @click.stop="toggle()" :title="playing ? '{{ __('Pause') }}' : '{{ __('Play') }}'"
                :aria-label="playing ? '{{ __('Pause') }}' : '{{ __('Play') }}'">
                <i class="fas" :class="playing ? 'fa-pause' : 'fa-play'"></i>
            </button>
            <button class="p-btn" @click="next()" :disabled="!hasNext()"
                title="{{ __('Next') }}" aria-label="{{ __('Next') }}"><i class="fas fa-forward-step flip-rtl"></i></button>
            <button class="p-btn p-more" :class="showMore && 'liked'" @click.stop="toggleMore()"
                title="{{ __('More') }}" aria-label="{{ __('More') }}" :aria-expanded="showMore.toString()">
                <i class="fas fa-bars"></i>
            </button>
        </div>
        <div class="p-progress">
            <span class="p-time" x-text="fmt(cur)">0:00</span>
            <div class="p-bar" @pointerdown.prevent="startScrub($event)" @pointermove="scrubMove($event)"
                @pointerup="endScrub($event)" @pointercancel="endScrub($event)" :class="scrubbing && 'dragging'"
                tabindex="0" role="slider"
                aria-label="{{ __('Seek') }}" :aria-valuemin="0" :aria-valuemax="Math.floor(dur)"
                :aria-valuenow="Math.floor(cur)" :aria-valuetext="fmt(cur) + ' / ' + fmt(dur)"
                @keydown.arrow-right.prevent="seek(document.documentElement.dir === 'rtl' ? -5 : 5)"
                @keydown.arrow-left.prevent="seek(document.documentElement.dir === 'rtl' ? 5 : -5)">
                <div class="p-buffered" :style="'width:' + buffered + '%'"></div>
                <div class="p-fill" :style="'width:' + pct + '%'"><span class="p-thumb"></span></div>
            </div>
            <span class="p-time" x-text="fmt(dur)">0:00</span>
        </div>
        <div class="p-vol">
            <button class="p-btn p-queue-btn" :class="showQueue && 'liked'" @click="toggleQueue()"
                x-show="queue.length > 1" title="{{ __('Up next') }}" :aria-pressed="showQueue"
                aria-label="{{ __('Up next') }}"><i class="fas fa-list-ol"></i></button>
            <button class="p-btn p-sleep-btn" :class="sleepActive && 'liked'" @click="toggleSleep()"
                :title="sleepActive ? '{{ __('Sleep timer') }}: ' + (sleepEndOfTrack ? '{{ __('End of track') }}' : fmt(sleepRemaining)) : '{{ __('Sleep timer') }}'"
                :aria-pressed="sleepActive" aria-label="{{ __('Sleep timer') }}"><i class="fas fa-moon"></i></button>
            <a href="#" class="p-btn" id="pDownload" title="{{ __('Download') }}" aria-label="{{ __('Download') }}"
                style="display:none; color:var(--text2); text-decoration:none;"><i class="fas fa-download"></i></a>
            <button class="p-btn" @click="muted=!muted" :aria-pressed="muted.toString()"
                :title="muted ? '{{ __('Unmute') }}' : '{{ __('Mute') }}'" :aria-label="muted ? '{{ __('Unmute') }}' : '{{ __('Mute') }}'">
                <i class="fas"
                    :class="muted ? 'fa-volume-xmark' : (vol > 0.5 ? 'fa-volume-high' : 'fa-volume-low')"></i>
            </button>
            <input type="range" class="vol-slider" min="0" max="1" step="0.02" x-model.number="vol" aria-label="{{ __('Volume') }}">
        </div>

        {{-- More controls (mobile) — revealed by the ☰ button --}}
        <div class="player-panel more-panel" x-show="showMore" x-transition.opacity
            @click.outside="showMore = false" style="display:none" role="dialog"
            aria-label="{{ __('Controls') }}">
            <div class="player-panel-hd">
                <span><i class="fas fa-sliders"></i> {{ __('Controls') }}</span>
                <button class="p-btn" @click="showMore = false" aria-label="{{ __('Close') }}">
                    <i class="fas fa-xmark"></i>
                </button>
            </div>
            <div class="player-panel-body more-body">
                <div class="more-transport">
                    <button class="p-btn p-mode" :class="repeat !== 'off' && 'liked'" @click="cycleRepeat()"
                        :title="modeLabel()" :aria-label="modeLabel()">
                        <i class="fas" :class="repeat === 'shuffle' ? 'fa-shuffle' : 'fa-repeat'"></i><sup x-show="repeat === 'one'" style="font-size:.55rem">1</sup>
                    </button>
                    <button class="p-btn" @click="prev()" :disabled="!hasPrev() && cur <= 3"
                        aria-label="{{ __('Previous') }}"><i class="fas fa-backward-step flip-rtl"></i></button>
                    <button class="p-btn" @click="next()" :disabled="!hasNext()"
                        aria-label="{{ __('Next') }}"><i class="fas fa-forward-step flip-rtl"></i></button>
                    <button class="p-btn" :class="showQueue && 'liked'" @click="toggleQueue()"
                        x-show="queue.length > 1" aria-label="{{ __('Up next') }}"><i class="fas fa-list-ol"></i></button>
                    <button class="p-btn" :class="sleepActive && 'liked'" @click="toggleSleep()"
                        aria-label="{{ __('Sleep timer') }}"><i class="fas fa-moon"></i></button>
                    <a class="p-btn" :href="downloadUrl" x-show="downloadUrl" download
                        title="{{ __('Download') }}" aria-label="{{ __('Download') }}"
                        style="text-decoration:none"><i class="fas fa-download"></i></a>
                </div>
                <div class="more-vol">
                    <button class="p-btn" @click="muted = !muted" :aria-pressed="muted.toString()"
                        :aria-label="muted ? '{{ __('Unmute') }}' : '{{ __('Mute') }}'">
                        <i class="fas"
                            :class="muted ? 'fa-volume-xmark' : (vol > 0.5 ? 'fa-volume-high' : 'fa-volume-low')"></i>
                    </button>
                    <input type="range" class="vol-slider" min="0" max="1" step="0.02" x-model.number="vol" aria-label="{{ __('Volume') }}">
                </div>
            </div>
        </div>

        {{-- Up next / queue panel --}}
        <div class="player-panel queue-panel" x-show="showQueue" x-transition.opacity
            @click.outside="showQueue = false" style="display:none" role="dialog"
            aria-label="{{ __('Up next') }}">
            <div class="player-panel-hd">
                <span><i class="fas fa-list-ol"></i> {{ __('Up next') }}</span>
                <button class="p-btn" @click="showQueue = false" aria-label="{{ __('Close') }}">
                    <i class="fas fa-xmark"></i>
                </button>
            </div>
            <div class="player-panel-body">
                <template x-for="(t, i) in queue" :key="t.id + '-' + i">
                    <div class="queue-row" :class="i === qIdx && 'current'" @click="jumpTo(i)">
                        <span class="queue-eq" x-show="i === qIdx && playing" aria-hidden="true">
                            <span></span><span></span><span></span>
                        </span>
                        <img :src="t.cover" class="queue-cover" alt="" loading="lazy">
                        <div class="queue-info">
                            <div class="queue-title" x-text="t.title"></div>
                            <div class="queue-qari" x-text="t.qari"></div>
                        </div>
                        <button class="p-btn queue-remove" x-show="i !== qIdx"
                            @click.stop="removeFromQueue(i)" aria-label="{{ __('Remove') }}">
                            <i class="fas fa-xmark"></i>
                        </button>
                    </div>
                </template>
            </div>
        </div>

        {{-- Sleep timer panel --}}
        <div class="player-panel sleep-panel" x-show="showSleep" x-transition.opacity
            @click.outside="showSleep = false" style="display:none" role="dialog"
            aria-label="{{ __('Sleep timer') }}">
            <div class="player-panel-hd">
                <span><i class="fas fa-moon"></i> {{ __('Sleep timer') }}</span>
                <button class="p-btn" @click="showSleep = false" aria-label="{{ __('Close') }}">
                    <i class="fas fa-xmark"></i>
                </button>
            </div>
            <div class="player-panel-body">
                <div x-show="sleepActive" class="sleep-active">
                    <span x-show="!sleepEndOfTrack">{{ __('Stops in') }} <strong x-text="fmt(sleepRemaining)"></strong></span>
                    <span x-show="sleepEndOfTrack">{{ __('Stops at end of track') }}</span>
                    <button class="btn btn-ghost btn-xs" @click="cancelSleep()">{{ __('Cancel') }}</button>
                </div>
                <div class="sleep-grid">
                    <template x-for="m in [5, 10, 15, 30, 45, 60]" :key="m">
                        <button class="sleep-opt" :class="sleepMinutes === m && 'active'"
                            @click="setSleep(m)"><span x-text="m"></span> {{ __('min') }}</button>
                    </template>
                </div>
                <button class="sleep-opt sleep-opt-wide" :class="sleepEndOfTrack && 'active'"
                    @click="setSleepEndOfTrack()">{{ __('End of track') }}</button>
            </div>
        </div>

        {{-- Full-screen now-playing (mobile) --}}
        <div class="np-screen" x-show="expanded" x-transition.opacity style="display:none"
            role="dialog" aria-modal="true" aria-label="{{ __('Now playing') }}">
            <div class="np-bg" :style="currentTrack && currentTrack.cover ? `background-image:url('${currentTrack.cover}')` : ''"></div>
            <div class="np-inner">
                <div class="np-hd">
                    <button class="p-btn" @click="collapsePlayer()" aria-label="{{ __('Collapse') }}">
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <span class="np-eyebrow">{{ __('Now playing') }}</span>
                    <button class="p-btn" :class="showQueue && 'liked'" @click="toggleQueue()"
                        aria-label="{{ __('Up next') }}"><i class="fas fa-list-ol"></i></button>
                </div>

                <div class="np-art">
                    <img :src="currentTrack ? currentTrack.cover : ''" alt="" class="np-cover">
                </div>

                <div class="np-meta">
                    <div class="np-title" x-text="currentTrack ? currentTrack.title : ''"></div>
                    <div class="np-qari" x-text="currentTrack ? currentTrack.qari : ''"></div>
                </div>

                <div class="np-progress">
                    <div class="np-bar" @pointerdown.prevent="startScrub($event)" @pointermove="scrubMove($event)"
                        @pointerup="endScrub($event)" @pointercancel="endScrub($event)" :class="scrubbing && 'dragging'"
                        tabindex="0" role="slider"
                        aria-label="{{ __('Seek') }}" :aria-valuenow="Math.floor(cur)" :aria-valuemax="Math.floor(dur)">
                        <div class="p-buffered np-buffered" :style="'width:' + buffered + '%'"></div>
                        <div class="np-fill" :style="'width:' + pct + '%'"><span class="p-thumb np-thumb"></span></div>
                    </div>
                    <div class="np-times">
                        <span x-text="fmt(cur)">0:00</span>
                        <span x-text="fmt(dur)">0:00</span>
                    </div>
                </div>

                <div class="np-controls">
                    <button class="p-btn p-mode" :class="repeat !== 'off' && 'liked'" @click="cycleRepeat()"
                        :aria-label="modeLabel()">
                        <i class="fas" :class="repeat === 'shuffle' ? 'fa-shuffle' : 'fa-repeat'"></i><sup x-show="repeat === 'one'" style="font-size:.55rem">1</sup>
                    </button>
                    <button class="p-btn" @click="prev()" :disabled="!hasPrev() && cur <= 3"
                        aria-label="{{ __('Previous') }}"><i class="fas fa-backward-step flip-rtl"></i></button>
                    <button class="p-btn np-play" @click="toggle()"
                        :aria-label="playing ? '{{ __('Pause') }}' : '{{ __('Play') }}'">
                        <i class="fas" :class="playing ? 'fa-pause' : 'fa-play'"></i>
                    </button>
                    <button class="p-btn" @click="next()" :disabled="!hasNext()"
                        aria-label="{{ __('Next') }}"><i class="fas fa-forward-step flip-rtl"></i></button>
                </div>

                <div class="np-actions">
                    <button class="p-btn p-like" :class="liked ? 'liked' : ''" @click="toggleLike()" x-show="currentId"
                        :aria-label="liked ? '{{ __('Liked') }}' : '{{ __('Like') }}'" :aria-pressed="liked">
                        <i :class="(liked ? 'fas' : 'far') + ' fa-heart'"></i>
                    </button>
                    <button class="p-btn" :class="sleepActive && 'liked'" @click="toggleSleep()"
                        aria-label="{{ __('Sleep timer') }}"><i class="fas fa-moon"></i></button>
                    <button class="p-btn" @click="muted=!muted" :aria-pressed="muted.toString()"
                        :aria-label="muted ? '{{ __('Unmute') }}' : '{{ __('Mute') }}'">
                        <i class="fas" :class="muted ? 'fa-volume-xmark' : 'fa-volume-high'"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endpersist

    {{-- PWA install prompt — persisted so it doesn't re-animate on every page --}}
    @persist('pwa-install')
    <div class="install-card" x-data="pwaInstall()" x-show="visible" x-transition.opacity style="display:none"
        role="region" aria-label="{{ __('Install Mojawad on this device') }}">
        <x-brand.mark :size="26" />
        <p class="install-text" x-show="!ios">{{ __('Install Mojawad on this device') }}</p>
        <p class="install-text" x-show="ios">{{ __('To install Mojawad, tap Share then Add to Home Screen.') }}</p>
        <button type="button" class="btn btn-primary btn-sm" x-show="!ios" @click="install()">
            <i class="fas fa-download"></i> {{ __('Install') }}
        </button>
        <button type="button" class="install-close" @click="dismiss()" aria-label="{{ __('Close') }}" title="{{ __('Close') }}">
            <i class="fas fa-xmark"></i>
        </button>
    </div>
    @endpersist

    {{-- Once per full load: everything here lives on window and survives wire:navigate. --}}
    <script data-navigate-once>
        window._likeEnabled = @json(auth()->check());

        // ── Likes store ──────────────────────────────────────────────────────
        // One Set of liked tilawa ids drives every heart on the page.
        // Guests: persisted in localStorage and merged into the account on login.
        // Signed-in: fetched once per page load from the server.
        window._guestLikeKey = 'tilawa_guest_likes';
        window._getGuestLikes = function () {
            try {
                return new Set((JSON.parse(localStorage.getItem(window._guestLikeKey) || '[]') || []).map(Number));
            } catch (e) {
                return new Set();
            }
        };
        window._setGuestLikes = function (set) {
            localStorage.setItem(window._guestLikeKey, JSON.stringify([...set]));
        };

        window._likedIds = window._likeEnabled ? new Set() : window._getGuestLikes();
        window.isTilawaLiked = function (id) {
            return window._likedIds.has(Number(id));
        };

        window._likedIdsReady = (async function () {
            if (!window._likeEnabled) return;
            try {
                const r = await fetch('/api/likes/ids', { headers: { 'Accept': 'application/json' } });
                if (r.ok) {
                    (await r.json()).ids.forEach((id) => window._likedIds.add(Number(id)));
                }
            } catch (e) {}
            window._paintLikeButtons();
        })();

        // Paint every [data-like-btn] heart from the store.
        window._paintLikeButtons = function () {
            document.querySelectorAll('[data-like-btn]').forEach((el) => {
                el.classList.toggle('liked', window.isTilawaLiked(el.dataset.likeBtn));
            });
        };

        // Single source of truth for toggling a like. Broadcasts the new state so
        // every like surface (player heart, buttons, counts) stays in sync.
        window.toggleTilawaLike = async function (id) {
            id = Number(id);
            if (!id) return null;

            const broadcast = (detail) => {
                window.dispatchEvent(new CustomEvent('tilawa-like-changed', { detail }));
                if (window.Livewire) {
                    window.Livewire.dispatch('tilawa-like-changed', { id: detail.id, liked: detail.liked });
                }
            };

            // Not signed in → keep the like locally until they authenticate.
            if (!window._likeEnabled) {
                const liked = !window._likedIds.has(id);
                liked ? window._likedIds.add(id) : window._likedIds.delete(id);
                window._setGuestLikes(window._likedIds);
                const detail = { id, liked, count: null };
                broadcast(detail);
                return detail;
            }

            const csrf = document.querySelector('meta[name=csrf-token]').content;
            try {
                const r = await fetch(`/api/like/${id}`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
                });
                if (!r.ok) throw new Error(r.status);
                const d = await r.json();
                d.liked ? window._likedIds.add(id) : window._likedIds.delete(id);
                broadcast({ id, liked: d.liked, count: d.count });
                return d;
            } catch (e) {
                window.showToast(@json(__('Something went wrong. Please try again.')), 'fa-circle-exclamation');
                return null;
            }
        };

        // Push locally-stored guest likes into the account once authenticated.
        window._syncGuestLikes = async function () {
            if (!window._likeEnabled) return;
            const likes = window._getGuestLikes();
            if (!likes.size) return;
            const csrf = document.querySelector('meta[name=csrf-token]').content;
            try {
                const r = await fetch('/api/likes/sync', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({ ids: [...likes] })
                });
                if (r.ok) {
                    likes.forEach((id) => window._likedIds.add(Number(id)));
                    localStorage.removeItem(window._guestLikeKey);
                    window._paintLikeButtons();
                }
            } catch (e) {}
        };
        document.addEventListener('livewire:init', () => {
            window._syncGuestLikes();
            // Repaint hearts + now-playing rows after Livewire swaps list DOM.
            if (window.Livewire && window.Livewire.hook) {
                window.Livewire.hook('morphed', () => {
                    window._paintLikeButtons();
                    window._paintSaveButtons();
                    window._paintFollowButtons();
                    window._paintNowPlaying();
                });
            }
        });

        // Keep every visible like-count and heart in sync, app-wide.
        window.addEventListener('tilawa-like-changed', (e) => {
            const { id, count } = e.detail;
            window._paintLikeButtons();
            if (typeof count !== 'number') return;
            document.querySelectorAll(`[data-like-count="${id}"]`).forEach((el) => {
                el.textContent = count.toLocaleString();
            });
        });

        // ── Reusable toast ───────────────────────────────────────────────────
        // One global toast used for likes/saves/share/errors. Reuses .copy-toast.
        // A `key` replaces any toast still showing with the same key instead of stacking.
        window.showToast = function (message, icon = '', key = '') {
            if (key) document.querySelectorAll(`.copy-toast[data-toast-key="${key}"]`).forEach((el) => el.remove());
            const toast = document.createElement('div');
            toast.className = 'copy-toast';
            toast.setAttribute('role', 'status');
            if (key) toast.dataset.toastKey = key;
            toast.innerHTML = (icon ? `<i class="fas ${icon}"></i> ` : '') + '';
            toast.appendChild(document.createTextNode(message));
            document.body.appendChild(toast);
            requestAnimationFrame(() => toast.classList.add('show'));
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => toast.remove(), 220);
            }, 2200);
        };

        // ── PWA install: keep the browser's install event for our own prompt ──
        if (!window._pwaInit) {
            window._pwaInit = true;
            window._installAfterSeconds = 5 * 3600;
            window._listenedSeconds = function () {
                try { return Number(localStorage.getItem('mojawad_listened_seconds')) || 0; } catch (e) { return 0; }
            };
            // Listening clock for this device: recitations and the radio both
            // count. Wall-clock deltas are capped so a sleeping tab can't jump it.
            let listenTick = Date.now();
            setInterval(() => {
                const now = Date.now();
                const delta = Math.min(60, Math.round((now - listenTick) / 1000));
                listenTick = now;
                const radio = window._quranRadio;
                const hearing = (window.globalAudio && !window.globalAudio.paused)
                    || (radio && radio.wanted && radio.sounding);
                if (!hearing || delta <= 0) return;
                const before = window._listenedSeconds();
                try { localStorage.setItem('mojawad_listened_seconds', String(before + delta)); } catch (e) { return; }
                if (before < window._installAfterSeconds && before + delta >= window._installAfterSeconds) {
                    window.dispatchEvent(new CustomEvent('pwa-listened'));
                }
            }, 15000);
            window.addEventListener('beforeinstallprompt', (e) => {
                e.preventDefault();
                window._deferredInstall = e;
                window.dispatchEvent(new CustomEvent('pwa-installable'));
            });
            window.addEventListener('appinstalled', () => {
                window._deferredInstall = null;
                window.dispatchEvent(new CustomEvent('pwa-installed'));
            });
        }

        // ── PWA service worker registration ──────────────────────────────────
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('/sw.js').catch(() => {});
            });
        }

        // ── Share helper ─────────────────────────────────────────────────────
        // Uses the native share sheet when available, otherwise copies the link
        // and shows the global toast. Reused by tilawa & qari pages.
        window.shareTilawa = function (url, title) {
            const data = { title: title || document.title, url: url || location.href };
            window.dispatchEvent(new CustomEvent('site-shared'));
            if (navigator.share) {
                navigator.share(data).catch(() => {});
                return;
            }
            navigator.clipboard.writeText(data.url).then(() => {
                window.showToast(@json(__('Link copied to clipboard')), 'fa-link');
            }).catch(() => {});
        };

        // ── Saves (bookmarks) store ──────────────────────────────────────────
        // Mirrors the likes store: guests keep saves in localStorage and they
        // sync into the account on login. window._savedIds is the source of truth.
        window._saveEnabled = window._likeEnabled;
        window._guestSaveKey = 'tilawa_guest_saves';
        window._getGuestSaves = function () {
            try {
                return new Set((JSON.parse(localStorage.getItem(window._guestSaveKey) || '[]') || []).map(Number));
            } catch (e) {
                return new Set();
            }
        };
        window._setGuestSaves = function (set) {
            localStorage.setItem(window._guestSaveKey, JSON.stringify([...set]));
        };

        window._savedIds = window._saveEnabled ? new Set() : window._getGuestSaves();
        window.isTilawaSaved = function (id) {
            return window._savedIds.has(Number(id));
        };

        window._savedIdsReady = (async function () {
            if (!window._saveEnabled) return;
            try {
                const r = await fetch('/api/saves/ids', { headers: { 'Accept': 'application/json' } });
                if (r.ok) {
                    (await r.json()).ids.forEach((id) => window._savedIds.add(Number(id)));
                }
            } catch (e) {}
            window._paintSaveButtons();
        })();

        window._paintSaveButtons = function () {
            document.querySelectorAll('[data-save-btn]').forEach((el) => {
                el.classList.toggle('saved', window.isTilawaSaved(el.dataset.saveBtn));
            });
        };

        // Single source of truth for toggling a save, broadcast app-wide.
        window.toggleTilawaSave = async function (id) {
            id = Number(id);
            if (!id) return null;

            const broadcast = (detail) => {
                window.dispatchEvent(new CustomEvent('tilawa-save-changed', { detail }));
                if (window.Livewire) {
                    window.Livewire.dispatch('tilawa-save-changed', { id: detail.id, saved: detail.saved });
                }
            };

            if (!window._saveEnabled) {
                const saved = !window._savedIds.has(id);
                saved ? window._savedIds.add(id) : window._savedIds.delete(id);
                window._setGuestSaves(window._savedIds);
                const detail = { id, saved };
                broadcast(detail);
                window.showToast(saved ? @json(__('Saved')) : @json(__('Removed from saved')),
                    saved ? 'fa-bookmark' : 'fa-circle-check');
                return detail;
            }

            const csrf = document.querySelector('meta[name=csrf-token]').content;
            try {
                const r = await fetch(`/api/save/${id}`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
                });
                if (!r.ok) throw new Error(r.status);
                const d = await r.json();
                d.saved ? window._savedIds.add(id) : window._savedIds.delete(id);
                broadcast({ id, saved: d.saved });
                window.showToast(d.saved ? @json(__('Saved')) : @json(__('Removed from saved')),
                    d.saved ? 'fa-bookmark' : 'fa-circle-check');
                return d;
            } catch (e) {
                window.showToast(@json(__('Something went wrong. Please try again.')), 'fa-circle-exclamation');
                return null;
            }
        };

        // Push locally-stored guest saves into the account once authenticated.
        window._syncGuestSaves = async function () {
            if (!window._saveEnabled) return;
            const saves = window._getGuestSaves();
            if (!saves.size) return;
            const csrf = document.querySelector('meta[name=csrf-token]').content;
            try {
                const r = await fetch('/api/saves/sync', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({ ids: [...saves] })
                });
                if (r.ok) {
                    saves.forEach((id) => window._savedIds.add(Number(id)));
                    localStorage.removeItem(window._guestSaveKey);
                    window._paintSaveButtons();
                }
            } catch (e) {}
        };
        document.addEventListener('livewire:init', () => window._syncGuestSaves());
        window.addEventListener('tilawa-save-changed', () => window._paintSaveButtons());

        // ── Follow (reciters) store ──────────────────────────────────────────
        // Mirrors saves: guests keep follows in localStorage, synced on login.
        window._followEnabled = window._likeEnabled;
        window._guestFollowKey = 'qari_guest_follows';
        window._getGuestFollows = function () {
            try {
                return new Set((JSON.parse(localStorage.getItem(window._guestFollowKey) || '[]') || []).map(Number));
            } catch (e) {
                return new Set();
            }
        };
        window._setGuestFollows = function (set) {
            localStorage.setItem(window._guestFollowKey, JSON.stringify([...set]));
        };

        window._followedQariIds = window._followEnabled ? new Set() : window._getGuestFollows();
        window.isQariFollowed = function (id) {
            return window._followedQariIds.has(Number(id));
        };

        window._followedQarisReady = (async function () {
            if (!window._followEnabled) return;
            try {
                const r = await fetch('/api/follows/ids', { headers: { 'Accept': 'application/json' } });
                if (r.ok) {
                    (await r.json()).ids.forEach((id) => window._followedQariIds.add(Number(id)));
                }
            } catch (e) {}
            window._paintFollowButtons();
        })();

        window._paintFollowButtons = function () {
            document.querySelectorAll('[data-follow-btn]').forEach((el) => {
                el.classList.toggle('following', window.isQariFollowed(el.dataset.followBtn));
            });
        };

        window.toggleQariFollow = async function (id) {
            id = Number(id);
            if (!id) return null;

            const broadcast = (detail) => {
                window.dispatchEvent(new CustomEvent('qari-follow-changed', { detail }));
                if (window.Livewire) {
                    window.Livewire.dispatch('qari-follow-changed', { id: detail.id, following: detail.following });
                }
            };

            if (!window._followEnabled) {
                const following = !window._followedQariIds.has(id);
                following ? window._followedQariIds.add(id) : window._followedQariIds.delete(id);
                window._setGuestFollows(window._followedQariIds);
                broadcast({ id, following });
                window.showToast(following ? @json(__('Following')) : @json(__('Unfollowed')),
                    following ? 'fa-circle-check' : 'fa-user-minus');
                return { following };
            }

            const csrf = document.querySelector('meta[name=csrf-token]').content;
            try {
                const r = await fetch(`/api/follow/${id}`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
                });
                if (!r.ok) throw new Error(r.status);
                const d = await r.json();
                d.following ? window._followedQariIds.add(id) : window._followedQariIds.delete(id);
                broadcast({ id, following: d.following, followers: d.followers });
                window.showToast(d.following ? @json(__('Following')) : @json(__('Unfollowed')),
                    d.following ? 'fa-circle-check' : 'fa-user-minus');
                return d;
            } catch (e) {
                window.showToast(@json(__('Something went wrong. Please try again.')), 'fa-circle-exclamation');
                return null;
            }
        };

        window._syncGuestFollows = async function () {
            if (!window._followEnabled) return;
            const follows = window._getGuestFollows();
            if (!follows.size) return;
            const csrf = document.querySelector('meta[name=csrf-token]').content;
            try {
                const r = await fetch('/api/follows/sync', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({ ids: [...follows] })
                });
                if (r.ok) {
                    follows.forEach((id) => window._followedQariIds.add(Number(id)));
                    localStorage.removeItem(window._guestFollowKey);
                    window._paintFollowButtons();
                }
            } catch (e) {}
        };
        document.addEventListener('livewire:init', () => window._syncGuestFollows());
        window.addEventListener('qari-follow-changed', () => window._paintFollowButtons());

        // ── Now-playing highlight ────────────────────────────────────────────
        window._paintNowPlaying = function () {
            const np = window._nowPlaying || {};
            document.querySelectorAll('[data-track-id]').forEach((el) => {
                const match = Number(el.dataset.trackId) === Number(np.id);
                el.classList.toggle('is-current', match);
                el.classList.toggle('is-playing', match && !!np.playing);
            });
        };
        window.addEventListener('tilawa-now-playing', window._paintNowPlaying);
        document.addEventListener('livewire:navigated', () => {
            window._paintNowPlaying();
            window._paintLikeButtons();
            window._paintSaveButtons();
            window._paintFollowButtons();
        });

        // ── Watch history ────────────────────────────────────────────────────
        // Mirrors the likes store: guests keep history in localStorage; on login
        // it is synced to the account. window._watchHistory is the in-memory
        // source of truth (most-recent first) the "Continue listening" rail reads.
        window._historyKey = 'tilawa_history';
        window._watchHistory = [];

        window._getLocalHistory = function () {
            try {
                return JSON.parse(localStorage.getItem(window._historyKey) || '[]') || [];
            } catch (e) {
                return [];
            }
        };
        window._setLocalHistory = function (arr) {
            localStorage.setItem(window._historyKey, JSON.stringify(arr.slice(0, 50)));
        };

        // Move/insert an entry at the front, deduped by id.
        window._upsertWatch = function (entry) {
            window._watchHistory = [entry, ...window._watchHistory.filter((e) => Number(e.id) !== Number(entry.id))].slice(0, 50);
        };

        window._historyChanged = function () {
            window.dispatchEvent(new CustomEvent('tilawa-history-changed'));
        };

        // Per-track resume positions shared with the audio player.
        window._readPositions = function () {
            try { return JSON.parse(localStorage.getItem('tilawa_positions') || '{}'); } catch (e) { return {}; }
        };

        let _lastHistorySave = 0; // gates the signed-in network POST (15s)
        let _lastHistoryTouch = 0; // gates in-memory/local churn (5s)
        // Single entry point called by the player as playback progresses.
        window._recordWatch = function (track, position, duration, completed, forced) {
            if (!track || !track.id) return;
            position = Math.floor(position || 0);
            duration = Math.floor(duration || track.duration || 0);
            if (!completed && position <= 5) return; // ignore accidental taps

            const now = Date.now();
            if (!forced && !completed && now - _lastHistoryTouch < 5000) return;
            _lastHistoryTouch = now;

            const entry = {
                id: track.id, title: track.title, qari: track.qari, cover: track.cover,
                url: track.url, download: track.download || '', duration,
                position, completed: !!completed, updated_at: Date.now()
            };
            window._upsertWatch(entry);
            window._historyChanged();

            if (!window._likeEnabled) {
                window._setLocalHistory(window._watchHistory);
                return;
            }

            if (!forced && !completed && now - _lastHistorySave < 15000) return;

            // Wall-clock listened since the last POST, capturing the heartbeat
            // delta. Clamped 0..60 server-side so seeks/idle jumps can't inflate it.
            const seconds = _lastHistorySave
                ? Math.min(60, Math.round((now - _lastHistorySave) / 1000))
                : 0;
            _lastHistorySave = now;

            // keepalive lets the request finish even if the page is unloading,
            // while still carrying the CSRF header (unlike navigator.sendBeacon).
            const csrf = document.querySelector('meta[name=csrf-token]').content;
            fetch('/api/history', {
                method: 'POST',
                keepalive: true,
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ id: entry.id, position, duration, completed: entry.completed, seconds })
            }).catch(() => {});
        };

        window._dismissWatch = function (id) {
            id = Number(id);
            window._watchHistory = window._watchHistory.filter((e) => Number(e.id) !== id);
            window._historyChanged();
            if (!window._likeEnabled) {
                window._setLocalHistory(window._watchHistory);
                return;
            }
            const csrf = document.querySelector('meta[name=csrf-token]').content;
            fetch(`/api/history/${id}`, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
            }).catch(() => {});
        };

        // Load history into memory: signed-in → server; guests → localStorage.
        // Server positions are merged into tilawa_positions so resume works on a
        // fresh device.
        window._refreshWatchHistory = async function () {
            if (!window._likeEnabled) {
                window._watchHistory = window._getLocalHistory();
                window._historyChanged();
                return;
            }
            try {
                const r = await fetch('/api/history', { headers: { 'Accept': 'application/json' } });
                if (r.ok) {
                    const data = await r.json();
                    window._watchHistory = data.items || [];
                    const map = window._readPositions();
                    window._watchHistory.forEach((e) => {
                        if (e.position > 10) map[e.id] = e.position;
                    });
                    localStorage.setItem('tilawa_positions', JSON.stringify(map));
                }
            } catch (e) {}
            window._historyChanged();
        };
        window._watchHistoryReady = window._refreshWatchHistory();
        document.addEventListener('livewire:navigated', () => window._refreshWatchHistory());

        // Push locally-stored guest history into the account once authenticated.
        window._syncGuestHistory = async function () {
            if (!window._likeEnabled) return;
            const items = window._getLocalHistory();
            if (!items.length) return;
            const csrf = document.querySelector('meta[name=csrf-token]').content;
            try {
                const r = await fetch('/api/history/sync', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ items })
                });
                if (r.ok) {
                    localStorage.removeItem(window._historyKey);
                    window._refreshWatchHistory();
                }
            } catch (e) {}
        };
        document.addEventListener('livewire:init', () => window._syncGuestHistory());

        // ── Play delegation ──────────────────────────────────────────────────
        // Any element with data-track is playable; clicking it queues every
        // sibling [data-track] inside the nearest [data-queue] container.
        window._parseTrack = function (el) {
            try { return JSON.parse(el.dataset.track); } catch (e) { return null; }
        };
        document.addEventListener('click', (e) => {
            const el = e.target.closest('[data-track]');
            if (!el) return;
            if (e.target.closest('a, [data-like-btn], [data-no-play]')) return;
            e.preventDefault();

            let queue = [window._parseTrack(el)];
            let idx = 0;
            const container = el.closest('[data-queue]');
            if (container) {
                const els = [...container.querySelectorAll('[data-track]')];
                queue = els.map(window._parseTrack).filter(Boolean);
                idx = queue.findIndex((t) => t && t.id === window._parseTrack(el)?.id);
                if (idx < 0) idx = 0;
            }
            if (queue[idx]) window._playerLoad(queue[idx], queue, idx);
        });

        // Legacy entry point (kept for any straggler callers).
        function playTilawa(id, url, title, qari, cover, duration, downloadUrl) {
            window._playerLoad({ id, url, title, qari, cover, duration, download: downloadUrl });
        }

        // ── Keyboard shortcuts ───────────────────────────────────────────────
        if (!window._kbInit) {
            window._kbInit = true;
            document.addEventListener('keydown', (e) => {
                if (e.target.matches('input, textarea, select, [contenteditable]')) return;
                if (e.ctrlKey || e.metaKey || e.altKey) return;
                if (e.key === '/') {
                    e.preventDefault();
                    window.dispatchEvent(new CustomEvent('open-global-search'));
                    return;
                }
                if (!window.globalAudio || !window.globalAudio.src) return;
                if (e.code === 'Space') {
                    e.preventDefault();
                    window.globalAudio.paused ? window.globalAudio.play() : window.globalAudio.pause();
                } else if (e.key === 'ArrowRight') {
                    window.globalAudio.currentTime = Math.min(window.globalAudio.currentTime + 10, window.globalAudio.duration || 0);
                } else if (e.key === 'ArrowLeft') {
                    window.globalAudio.currentTime = Math.max(window.globalAudio.currentTime - 10, 0);
                }
            });
        }

        document.addEventListener('alpine:init', () => {
            Alpine.data('audioPlayer', () => ({
                audio: null,
                playing: false,
                cur: 0,
                dur: 0,
                pct: 0,
                buffered: 0,
                scrubbing: false,
                _scrubEl: null,
                vol: 1,
                muted: false,
                rate: 1,
                rates: [1, 1.25, 1.5, 1.75, 2, 0.75],
                repeat: 'off',
                modes: {
                    off: { label: @json(__('Repeat off')), hint: @json(__('Repeat off: the list plays once, in order')), icon: 'fa-arrow-right-long flip-rtl' },
                    all: { label: @json(__('Repeat all')), hint: @json(__('Repeat all: the list starts over when it ends')), icon: 'fa-repeat' },
                    one: { label: @json(__('Repeat current')), hint: @json(__('Repeat current: this tilawa plays again when it ends')), icon: 'fa-rotate-right' },
                    shuffle: { label: @json(__('Shuffle')), hint: @json(__('Shuffle: the list plays in random order')), icon: 'fa-shuffle' },
                },
                _shuffleSeen: [],
                _shuffleBack: [],
                queue: [],
                qIdx: -1,
                currentId: null,
                currentTrack: null,
                downloadUrl: '',
                liked: false,
                likePop: false,
                likeLoading: false,
                _lastSave: 0,
                _lastCountedId: null,
                // ── Queue panel + sleep timer + mobile full-screen ──
                compact: window.matchMedia('(max-width: 768px)').matches,
                expanded: false,
                showQueue: false,
                showSleep: false,
                showMore: false,
                sleepMinutes: 0,
                sleepEndOfTrack: false,
                sleepRemaining: 0,
                _sleepInterval: null,
                init() {
                    if (!window.globalAudio) {
                        window.globalAudio = new Audio();
                    }
                    this.audio = window.globalAudio;

                    window._playerLoad = (d, queue, idx) => {
                        this.resetShuffle();
                        this.load(d, queue, idx);
                    };

                    const compactQuery = window.matchMedia('(max-width: 768px)');
                    compactQuery.addEventListener('change', (e) => {
                        this.compact = e.matches;
                        if (!e.matches) this.collapsePlayer();
                    });

                    // Leaving the page closes the full-screen view and any open panel.
                    document.addEventListener('livewire:navigate', () => {
                        this.showQueue = this.showSleep = this.showMore = false;
                        this.collapsePlayer();
                    });

                    // ── Restore saved prefs (volume / mute / speed / repeat) ──
                    try {
                        const prefs = JSON.parse(localStorage.getItem('tilawa_prefs') || '{}');
                        if (typeof prefs.vol === 'number') this.vol = prefs.vol;
                        if (typeof prefs.muted === 'boolean') this.muted = prefs.muted;
                        if (typeof prefs.rate === 'number' && this.rates.includes(prefs.rate)) this.rate = prefs.rate;
                        if (['off', 'all', 'one', 'shuffle'].includes(prefs.repeat)) this.repeat = prefs.repeat;
                    } catch (e) {}
                    this.audio.volume = this.vol;
                    this.audio.muted = this.muted;
                    this.audio.playbackRate = this.rate;

                    this.$watch('vol', (v) => { this.audio.volume = v; this.savePrefs(); });
                    this.$watch('muted', (m) => { this.audio.muted = m; this.savePrefs(); });

                    this.audio.addEventListener('timeupdate', () => {
                        this.cur = this.audio.currentTime;
                        this.dur = this.audio.duration || this.dur;
                        this.pct = this.dur ? (this.cur / this.dur) * 100 : 0;
                        this.updateBuffered();
                        this.saveProgress();
                    });
                    this.audio.addEventListener('progress', () => this.updateBuffered());

                    this.audio.addEventListener('ended', () => this.onEnded());
                    this.audio.addEventListener('play',  () => { this.playing = true;  this.saveProgress(true); this.announce(); this.countPlay(); });
                    this.audio.addEventListener('pause', () => { this.playing = false; this.saveProgress(true); this.announce(); });
                    window.addEventListener('beforeunload', () => this.saveProgress(true));

                    this.setupMediaSessionHandlers();

                    // Reflect like changes made anywhere else for the current track.
                    window.addEventListener('tilawa-like-changed', (e) => {
                        if (Number(e.detail.id) !== Number(this.currentId)) return;
                        const wasLiked = this.liked;
                        this.liked = e.detail.liked;
                        if (this.liked && !wasLiked) {
                            this.likePop = true;
                            setTimeout(() => { this.likePop = false; }, 450);
                        }
                    });

                    // ── Restore now-playing track ──
                    // During SPA navigation (wire:navigate) window.globalAudio stays
                    // alive, so this only does real work after a hard reload / new tab.
                    if (this.audio.src) {
                        this.cur = this.audio.currentTime;
                        this.dur = this.audio.duration || this.dur;
                        this.pct = this.dur ? (this.cur / this.dur) * 100 : 0;
                        this.playing = !this.audio.paused;
                        this.announce();
                    } else {
                        let d = null;
                        try { d = JSON.parse(localStorage.getItem('tilawa_player') || 'null'); } catch (e) {}
                        if (d && d.src) {
                            document.getElementById('pCover').src = d.cover || '';
                            document.getElementById('pTitle').textContent = d.title || '';
                            document.getElementById('pQari').textContent = d.qari || '';
                            if (d.downloadUrl) {
                                document.getElementById('pDownload').href = d.downloadUrl;
                                document.getElementById('pDownload').style.display = 'inline-block';
                            }
                            document.getElementById('playerBar').classList.remove('hidden');

                            this.currentId = d.id || null;
                            this.currentTrack = {
                                id: d.id, title: d.title, qari: d.qari, cover: d.cover,
                                url: d.src, download: d.downloadUrl || '', duration: d.duration || 0
                            };
                            this.queue = Array.isArray(d.queue) ? d.queue : [];
                            this.qIdx = typeof d.qIdx === 'number' ? d.qIdx : -1;
                            this.fetchLikeStatus();
                            this.announce();

                            this.audio.src = d.src;
                            this.dur = d.duration || 0;

                            this.audio.addEventListener('loadedmetadata', () => {
                                if (d.time) this.audio.currentTime = d.time;
                            }, { once: true });
                        }
                    }
                },
                savePrefs() {
                    localStorage.setItem('tilawa_prefs', JSON.stringify({
                        vol: this.vol, muted: this.muted, rate: this.rate, repeat: this.repeat
                    }));
                },
                saveProgress(force = false) {
                    const now = Date.now();
                    if (!force && now - this._lastSave < 1000) return;
                    this._lastSave = now;
                    if (!this.audio.src) return;
                    localStorage.setItem('tilawa_player', JSON.stringify({
                        id: this.currentId,
                        src: this.audio.src,
                        time: this.audio.currentTime,
                        playing: !this.audio.paused,
                        title: document.getElementById('pTitle').textContent,
                        qari: document.getElementById('pQari').textContent,
                        cover: document.getElementById('pCover').src,
                        duration: this.dur,
                        downloadUrl: document.getElementById('pDownload').href || '',
                        queue: this.queue.slice(0, 100),
                        qIdx: this.qIdx
                    }));
                    this.savePosition();
                    this.updatePositionState();
                    if (this.currentTrack) {
                        window._recordWatch(this.currentTrack, this.cur, this.dur, false, force);
                    }
                },
                // ── Per-track resume ──
                _positions() {
                    try { return JSON.parse(localStorage.getItem('tilawa_positions') || '{}'); } catch (e) { return {}; }
                },
                savePosition() {
                    if (!this.currentId || !this.dur) return;
                    const map = this._positions();
                    if (this.cur > 10 && this.cur < this.dur - 15) {
                        map[this.currentId] = Math.floor(this.cur);
                    } else {
                        delete map[this.currentId];
                    }
                    const keys = Object.keys(map);
                    if (keys.length > 80) delete map[keys[0]];
                    localStorage.setItem('tilawa_positions', JSON.stringify(map));
                },
                clearPosition(id) {
                    const map = this._positions();
                    delete map[id];
                    localStorage.setItem('tilawa_positions', JSON.stringify(map));
                },
                load(d, queue = null, idx = null) {
                    if (!d) return;
                    if (Array.isArray(queue) && queue.length) {
                        this.queue = queue;
                        this.qIdx = idx ?? queue.findIndex((t) => t.id === d.id);
                    } else {
                        const found = this.queue.findIndex((t) => t.id === d.id);
                        if (found >= 0) { this.qIdx = found; } else { this.queue = [d]; this.qIdx = 0; }
                    }

                    document.getElementById('pCover').src = d.cover;
                    document.getElementById('pTitle').textContent = d.title;
                    document.getElementById('pQari').textContent = d.qari;
                    this.currentId = d.id || null;
                    this.currentTrack = d;
                    this.fetchLikeStatus();
                    const dl = d.download || d.downloadUrl;
                    this.downloadUrl = dl || '';
                    if (dl) {
                        document.getElementById('pDownload').href = dl;
                        document.getElementById('pDownload').style.display = 'inline-block';
                    } else {
                        document.getElementById('pDownload').style.display = 'none';
                    }
                    document.getElementById('playerBar').classList.remove('hidden');

                    this.audio.pause();

                    const resume = this._positions()[d.id] || 0;
                    if (this.audio.src !== d.url) {
                        this.audio.src = d.url;
                        this.audio.load();
                        if (resume > 10) {
                            this.audio.addEventListener('loadedmetadata', () => {
                                if (Number(this.currentId) === Number(d.id)) this.audio.currentTime = resume;
                            }, { once: true });
                        }
                    } else if (resume > 10) {
                        this.audio.currentTime = resume;
                    } else {
                        this.audio.currentTime = 0;
                    }

                    this.audio.volume = this.vol;
                    this.audio.muted = this.muted;
                    this.audio.playbackRate = this.rate;
                    this.dur = d.duration || 0;
                    this.audio.play().catch(() => {});
                    this.setMediaMetadata(d);
                    this.announce();
                    this.saveProgress(true);
                },
                updateBuffered() {
                    try {
                        const b = this.audio.buffered;
                        if (!b.length || !this.audio.duration) { this.buffered = 0; return; }
                        const end = b.end(b.length - 1);
                        this.buffered = Math.min(100, (end / this.audio.duration) * 100);
                    } catch (e) {}
                },
                announce() {
                    window._nowPlaying = { id: this.currentId, playing: this.playing };
                    window.dispatchEvent(new CustomEvent('tilawa-now-playing', { detail: window._nowPlaying }));
                },
                // Count a play once per distinct track playback, app-wide.
                countPlay() {
                    if (!this.currentId || this.currentId === this._lastCountedId) return;
                    this._lastCountedId = this.currentId;
                    const id = this.currentId;
                    const csrf = document.querySelector('meta[name=csrf-token]').content;
                    fetch(`/api/play/${id}`, {
                        method: 'POST', keepalive: true,
                        headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
                    })
                        .then((r) => (r.ok ? r.json() : null))
                        .then((d) => {
                            if (!d || typeof d.plays !== 'number') return;
                            document.querySelectorAll(`[data-play-count="${id}"]`).forEach((el) => {
                                el.textContent = d.plays.toLocaleString();
                            });
                        })
                        .catch(() => {});
                },
                // ── Queue ──
                hasNext() {
                    if (this.repeat === 'shuffle') return this.queue.length > 1;
                    return this.qIdx < this.queue.length - 1 || (this.repeat === 'all' && this.queue.length > 1);
                },
                hasPrev() {
                    if (this.repeat === 'shuffle') return this._shuffleBack.length > 0;
                    return this.qIdx > 0 || (this.repeat === 'all' && this.queue.length > 1);
                },
                resetShuffle() {
                    this._shuffleSeen = [];
                    this._shuffleBack = [];
                },
                // Picks a track not yet heard in this shuffle run; once all have played, a new run starts.
                shuffleIndex() {
                    const current = this.queue[this.qIdx]?.id;
                    if (current != null && !this._shuffleSeen.includes(current)) this._shuffleSeen.push(current);
                    const others = this.queue.map((t, i) => i).filter((i) => i !== this.qIdx);
                    let pool = others.filter((i) => !this._shuffleSeen.includes(this.queue[i].id));
                    if (!pool.length) {
                        this._shuffleSeen = current != null ? [current] : [];
                        pool = others;
                    }
                    return pool[Math.floor(Math.random() * pool.length)];
                },
                next() {
                    if (!this.queue.length) return;
                    if (this.repeat === 'shuffle' && this.queue.length > 1) {
                        const i = this.shuffleIndex();
                        if (this.currentId != null) this._shuffleBack.push(this.currentId);
                        this.load(this.queue[i], this.queue, i);
                        return;
                    }
                    let i = this.qIdx + 1;
                    if (i >= this.queue.length) {
                        if (this.repeat !== 'all') return;
                        i = 0;
                    }
                    this.load(this.queue[i], this.queue, i);
                },
                prev() {
                    if (this.audio.currentTime > 3 || !this.queue.length) {
                        this.audio.currentTime = 0;
                        return;
                    }
                    if (this.repeat === 'shuffle') {
                        while (this._shuffleBack.length) {
                            const id = this._shuffleBack.pop();
                            const back = this.queue.findIndex((t) => t.id === id);
                            if (back >= 0 && back !== this.qIdx) {
                                this.load(this.queue[back], this.queue, back);
                                return;
                            }
                        }
                        this.audio.currentTime = 0;
                        return;
                    }
                    let i = this.qIdx - 1;
                    if (i < 0) {
                        if (this.repeat !== 'all') { this.audio.currentTime = 0; return; }
                        i = this.queue.length - 1;
                    }
                    this.load(this.queue[i], this.queue, i);
                },
                onEnded() {
                    this.playing = false;
                    if (this.currentTrack) {
                        window._recordWatch(this.currentTrack, this.dur, this.dur, true, true);
                    }
                    if (this.currentId) this.clearPosition(this.currentId);
                    // Sleep timer set to "end of track" — stop here.
                    if (this.sleepEndOfTrack) {
                        this.cancelSleep();
                        this.saveProgress(true);
                        this.announce();
                        return;
                    }
                    if (this.repeat === 'one') {
                        this.audio.currentTime = 0;
                        this.audio.play().catch(() => {});
                        return;
                    }
                    if (this.hasNext()) {
                        this.next();
                        return;
                    }
                    this.saveProgress(true);
                    this.announce();
                },
                cycleRepeat() {
                    this.repeat = { off: 'all', all: 'one', one: 'shuffle', shuffle: 'off' }[this.repeat] || 'off';
                    if (this.repeat === 'shuffle') this.resetShuffle();
                    this.savePrefs();
                    const mode = this.modes[this.repeat];
                    window.showToast(mode.hint, mode.icon, 'player-mode');
                },
                modeLabel() {
                    return this.modes[this.repeat]?.label || this.modes.off.label;
                },
                cycleRate() {
                    const i = this.rates.indexOf(this.rate);
                    this.rate = this.rates[(i + 1) % this.rates.length];
                    this.audio.playbackRate = this.rate;
                    this.savePrefs();
                },
                // ── Media Session (lock screen / hardware keys) ──
                setMediaMetadata(d) {
                    if (!('mediaSession' in navigator)) return;
                    try {
                        navigator.mediaSession.metadata = new MediaMetadata({
                            title: d.title || '',
                            artist: d.qari || '',
                            album: 'Mojawad',
                            artwork: d.cover ? [{ src: d.cover, sizes: '512x512', type: 'image/jpeg' }] : []
                        });
                    } catch (e) {}
                },
                setupMediaSessionHandlers() {
                    if (!('mediaSession' in navigator)) return;
                    const set = (action, fn) => {
                        try { navigator.mediaSession.setActionHandler(action, fn); } catch (e) {}
                    };
                    set('play', () => this.audio.play());
                    set('pause', () => this.audio.pause());
                    set('previoustrack', () => this.prev());
                    set('nexttrack', () => this.next());
                    set('seekbackward', () => this.seek(-10));
                    set('seekforward', () => this.seek(10));
                    set('seekto', (e) => { if (typeof e.seekTime === 'number') this.audio.currentTime = e.seekTime; });
                },
                updatePositionState() {
                    if (!('mediaSession' in navigator) || !navigator.mediaSession.setPositionState) return;
                    if (!this.audio.duration || isNaN(this.audio.duration)) return;
                    try {
                        navigator.mediaSession.setPositionState({
                            duration: this.audio.duration,
                            playbackRate: this.audio.playbackRate,
                            position: Math.min(this.audio.currentTime, this.audio.duration)
                        });
                    } catch (e) {}
                },
                toggle() {
                    this.playing ? this.audio.pause() : this.audio.play()
                },
                seek(s) {
                    if (this.audio) this.audio.currentTime = Math.max(0, Math.min(this.audio
                        .currentTime + s, this.audio.duration || 0))
                },
                startScrub(e) {
                    if (!this.dur) return;
                    this.scrubbing = true;
                    this._scrubEl = e.currentTarget;
                    try {
                        this._scrubEl.setPointerCapture(e.pointerId);
                    } catch (_) {}
                    this.scrubTo(e);
                },
                scrubMove(e) {
                    if (this.scrubbing) {
                        this.scrubTo(e);
                    }
                },
                endScrub(e) {
                    if (!this.scrubbing) return;
                    this.scrubbing = false;
                    try {
                        this._scrubEl.releasePointerCapture(e.pointerId);
                    } catch (_) {}
                },
                scrubTo(e) {
                    const el = this._scrubEl;
                    if (!el || !this.dur) return;
                    const r = el.getBoundingClientRect();
                    let ratio = (e.clientX - r.left) / r.width;
                    if (document.documentElement.dir === 'rtl') {
                        ratio = 1 - ratio;
                    }
                    ratio = Math.max(0, Math.min(1, ratio));
                    this.cur = ratio * this.dur;
                    this.pct = ratio * 100;
                    this.audio.currentTime = this.cur;
                },
                async fetchLikeStatus() {
                    this.liked = false;
                    if (!this.currentId) return;
                    await window._likedIdsReady;
                    this.liked = window.isTilawaLiked(this.currentId);
                },
                async toggleLike() {
                    if (!this.currentId || this.likeLoading) return;
                    this.likeLoading = true;
                    await window.toggleTilawaLike(this.currentId);
                    this.likeLoading = false;
                },
                // ── Mobile full-screen now-playing ──
                expandPlayer() {
                    if (!this.compact || !this.currentTrack) return;
                    this.expanded = true;
                    document.body.style.overflow = 'hidden';
                    this.$nextTick(() => this.$root.querySelector('.np-hd .p-btn')?.focus());
                },
                collapsePlayer() {
                    if (!this.expanded) return;
                    this.expanded = false;
                    document.body.style.overflow = '';
                },
                // Escape closes the top-most layer: a panel first, then the full-screen view.
                closeTopLayer() {
                    if (this.showQueue || this.showSleep || this.showMore) {
                        this.showQueue = this.showSleep = this.showMore = false;
                        return;
                    }
                    this.collapsePlayer();
                },
                // ── More-controls panel (mobile) ──
                toggleMore() {
                    this.showMore = !this.showMore;
                    if (this.showMore) {
                        this.showQueue = false;
                        this.showSleep = false;
                    }
                },
                // ── Up-next queue panel ──
                toggleQueue() {
                    this.showQueue = !this.showQueue;
                    if (this.showQueue) {
                        this.showSleep = false;
                        this.showMore = false;
                    }
                },
                jumpTo(i) {
                    if (this.queue[i]) this.load(this.queue[i], this.queue, i);
                },
                removeFromQueue(i) {
                    if (i === this.qIdx || i < 0 || i >= this.queue.length) return;
                    this.queue.splice(i, 1);
                    if (i < this.qIdx) this.qIdx--;
                    this.saveProgress(true);
                },
                // ── Sleep timer ──
                toggleSleep() {
                    this.showSleep = !this.showSleep;
                    if (this.showSleep) {
                        this.showQueue = false;
                        this.showMore = false;
                    }
                },
                get sleepActive() {
                    return this.sleepMinutes > 0 || this.sleepEndOfTrack;
                },
                setSleep(min) {
                    this.cancelSleep();
                    this.sleepMinutes = min;
                    this.sleepEndOfTrack = false;
                    this.sleepRemaining = min * 60;
                    this._sleepInterval = setInterval(() => this.tickSleep(), 1000);
                    this.showSleep = false;
                },
                setSleepEndOfTrack() {
                    this.cancelSleep();
                    this.sleepEndOfTrack = true;
                    this.showSleep = false;
                },
                tickSleep() {
                    this.sleepRemaining--;
                    if (this.sleepRemaining <= 0) {
                        this.audio.pause();
                        this.cancelSleep();
                    }
                },
                cancelSleep() {
                    if (this._sleepInterval) clearInterval(this._sleepInterval);
                    this._sleepInterval = null;
                    this.sleepMinutes = 0;
                    this.sleepEndOfTrack = false;
                    this.sleepRemaining = 0;
                },
                fmt(s) {
                    if (!s || isNaN(s)) return '0:00';
                    return Math.floor(s / 60) + ':' + (Math.floor(s % 60) < 10 ? '0' : '') + Math.floor(
                        s % 60)
                },
            }));

            // Install prompt: only after five hours of listening on this device,
            // never when already installed, and never again once it is closed.
            Alpine.data('pwaInstall', () => ({
                visible: false,
                ios: false,
                dismissKey: 'mojawad_install_dismissed',
                init() {
                    const standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;
                    if (standalone || this.dismissed()) return;

                    const ua = navigator.userAgent;
                    this.ios = /iphone|ipad|ipod/i.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
                    window.addEventListener('pwa-installable', () => this.reveal());
                    window.addEventListener('pwa-listened', () => this.reveal());
                    window.addEventListener('pwa-installed', () => this.dismiss());
                    this.reveal();
                },
                // Storage that can't be read can't remember a dismissal either,
                // so the prompt stays away rather than coming back every visit.
                dismissed() {
                    try { return localStorage.getItem(this.dismissKey) !== null; } catch (e) { return true; }
                },
                reveal() {
                    if (this.dismissed() || window._listenedSeconds() < window._installAfterSeconds) return;
                    if (this.ios || window._deferredInstall) this.visible = true;
                },
                async install() {
                    const prompt = window._deferredInstall;
                    if (!prompt) return;
                    this.visible = false;
                    prompt.prompt();
                    await prompt.userChoice;
                    window._deferredInstall = null;
                    this.dismiss();
                },
                dismiss() {
                    this.visible = false;
                    try { localStorage.setItem(this.dismissKey, String(Date.now())); } catch (e) {}
                },
            }));

            Alpine.data('navIsland', () => ({
                user: false,
                search: false,
                q: '',
                busy: false,
                results: { surahs: [], qaris: [], tilawat: [] },
                failed: false,
                _searchSeq: 0,
                recent: [],
                activeIndex: -1,
                recentKey: 'mojawad_recent_searches',
                get hasResults() {
                    return this.results.surahs.length || this.results.qaris.length || this.results.tilawat.length;
                },
                // Option index offsets: surahs first, then qaris, then tilawat.
                get qOffset() {
                    return this.results.surahs.length;
                },
                get tOffset() {
                    return this.results.surahs.length + this.results.qaris.length;
                },
                // Flat list of result urls for keyboard navigation.
                get flatResults() {
                    return [...this.results.surahs, ...this.results.qaris, ...this.results.tilawat];
                },
                get showRecent() {
                    return this.search && this.q.trim().length < 2 && this.recent.length > 0;
                },
                loadRecent() {
                    try {
                        this.recent = JSON.parse(localStorage.getItem(this.recentKey) || '[]') || [];
                    } catch (e) {
                        this.recent = [];
                    }
                },
                pushRecent(term) {
                    term = (term || '').trim();
                    if (term.length < 2) return;
                    this.recent = [term, ...this.recent.filter((t) => t !== term)].slice(0, 6);
                    try { localStorage.setItem(this.recentKey, JSON.stringify(this.recent)); } catch (e) {}
                },
                clearRecent() {
                    this.recent = [];
                    try { localStorage.removeItem(this.recentKey); } catch (e) {}
                },
                useRecent(term) {
                    this.q = term;
                    this.go();
                    this.$nextTick(() => this.$refs.sq.focus());
                },
                openSearch() {
                    this.search = true;
                    this.loadRecent();
                    this.$nextTick(() => this.$refs.sq.focus());
                },
                closeSearch() {
                    this.search = false;
                    this.q = '';
                    this.failed = false;
                    this._searchSeq++;
                    this.busy = false;
                    this.results = { surahs: [], qaris: [], tilawat: [] };
                    this.activeIndex = -1;
                },
                closeAll() {
                    this.user = false;
                    this.closeSearch();
                },
                async go() {
                    const q = this.q.trim();
                    const seq = ++this._searchSeq;
                    this.activeIndex = -1;
                    this.failed = false;
                    if (q.length < 2) {
                        this.results = { surahs: [], qaris: [], tilawat: [] };
                        this.busy = false;
                        return;
                    }
                    this.busy = true;
                    try {
                        const r = await fetch('/api/search?q=' + encodeURIComponent(q), {
                            headers: { 'Accept': 'application/json' }
                        });
                        if (!r.ok) throw new Error(r.status);
                        const data = await r.json();
                        // A slower, older request must not overwrite newer results.
                        if (seq !== this._searchSeq) return;
                        this.results = { surahs: [], qaris: [], tilawat: [], ...data };
                        window.dispatchEvent(new CustomEvent('site-searched', {
                            detail: { q, count: this.flatResults.length },
                        }));
                    } catch (e) {
                        if (seq !== this._searchSeq) return;
                        this.results = { surahs: [], qaris: [], tilawat: [] };
                        this.failed = true;
                    } finally {
                        if (seq === this._searchSeq) this.busy = false;
                    }
                },
                move(delta) {
                    const n = this.flatResults.length;
                    if (!n) return;
                    this.activeIndex = (this.activeIndex + delta + n) % n;
                },
                onEnter() {
                    const item = this.flatResults[this.activeIndex];
                    if (item) {
                        this.goTo(item.url);
                    } else if (this.flatResults.length) {
                        this.goTo(this.flatResults[0].url);
                    }
                },
                goTo(url) {
                    this.pushRecent(this.q);
                    this.closeSearch();
                    window.Livewire ? window.Livewire.navigate(url) : (location.href = url);
                },
            }));

            // ── Live Qur'an radio engine ──────────────────────────────────────
            // One Audio element for the whole session (survives wire:navigate).
            // The radio is always live: a resume, a dropped network or a long
            // stall reconnects to the live edge instead of replaying a stale
            // buffer like a recording. While the radio card is on screen the
            // stream stays connected but muted ("warm"), so play is instant.
            window._quranRadioEngine = () => {
                if (window._quranRadio) return window._quranRadio;

                const stream = 'https://n0e.radiojar.com/8s5u5tpdtwzuv';
                const freshMs = 10000;
                const connectMs = 15000;
                const stallMs = 4000;
                const maxLagMs = 8000;
                const idleMs = 120000;
                const audio = new Audio();
                audio.preload = 'auto';

                const engine = {
                    audio,
                    wanted: false,
                    warming: false,
                    warmBlocked: false,
                    cardInView: false,
                    playerHooked: false,
                    lastActivity: Date.now(),
                    sounding: false,
                    connecting: false,
                    connectedAt: 0,
                    lagMs: 0,
                    waitingSince: 0,
                    retries: 0,
                    retryTimer: null,
                    stallTimer: null,
                    idleTimer: null,
                    coolTimer: null,
                    active() {
                        return this.wanted || this.warming;
                    },
                    emit() {
                        const live = this.wanted && this.sounding;
                        if (live && !this.heardAt) this.heardAt = Date.now();
                        if (!live && this.heardAt) this.logListening(true);
                        window.dispatchEvent(new CustomEvent('quran-radio-state', {
                            detail: { active: this.wanted, live },
                        }));
                    },
                    // Signed-in listeners get the audible stretch logged for their
                    // stats, in heartbeats so a closed tab loses at most one.
                    heardAt: 0,
                    logListening(ended) {
                        if (!this.heardAt) return;
                        const now = Date.now();
                        const seconds = Math.min(60, Math.round((now - this.heardAt) / 1000));
                        this.heardAt = ended ? 0 : now;
                        if (!window._likeEnabled || seconds <= 0) return;
                        fetch('/api/radio/listen', {
                            method: 'POST',
                            keepalive: true,
                            headers: {
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                            },
                            body: JSON.stringify({ seconds }),
                        }).catch(() => {});
                    },
                    clearTimers() {
                        clearTimeout(this.retryTimer);
                        clearTimeout(this.stallTimer);
                        clearTimeout(this.idleTimer);
                    },
                    connect() {
                        this.clearTimers();
                        this.connecting = true;
                        this.sounding = false;
                        this.lagMs = 0;
                        this.waitingSince = 0;
                        // Re-assigning src restarts the request at the live edge. The
                        // stream rejects query strings, so no cache-buster.
                        audio.src = stream;
                        audio.load();
                        this.connectedAt = Date.now();
                        // An unplayed pre-buffer goes stale, so let it go.
                        this.idleTimer = setTimeout(() => { if (!this.active()) this.release(); }, freshMs);
                    },
                    release() {
                        this.clearTimers();
                        this.connecting = false;
                        this.sounding = false;
                        if (audio.getAttribute('src')) {
                            audio.removeAttribute('src');
                            audio.load();
                        }
                    },
                    // Load failures surface through the `error` event; an AbortError
                    // only means a reconnect replaced the source mid-start.
                    start() {
                        const listening = this.wanted;
                        audio.play().catch((e) => {
                            if (!e || e.name !== 'NotAllowedError') return;
                            if (listening && this.wanted) {
                                this.wanted = false;
                                this.release();
                                this.emit();
                            } else if (!listening && this.warming) {
                                // Muted autoplay is blocked here: fall back to a plain pre-buffer.
                                this.warming = false;
                                this.warmBlocked = true;
                                this.connect();
                            }
                        });
                    },
                    play() {
                        if (window.globalAudio && !window.globalAudio.paused) window.globalAudio.pause();
                        clearTimeout(this.coolTimer);
                        const warmed = this.warming && audio.getAttribute('src') && !audio.error;
                        const fresh = audio.getAttribute('src') && !audio.error
                            && Date.now() - this.connectedAt < freshMs;
                        this.warming = false;
                        this.wanted = true;
                        this.retries = 0;
                        audio.muted = false;
                        if (!warmed && !fresh) this.connect();
                        this.emit();
                        this.start();
                    },
                    // Pausing keeps a live stream flowing silently when it can, so
                    // resuming is instant and still at the live edge.
                    pause() {
                        this.wanted = false;
                        if (!audio.paused && this.sounding && this.canWarm()) {
                            audio.muted = true;
                            this.warming = true;
                            this.scheduleCool();
                            this.emit();
                            return;
                        }
                        this.stop();
                    },
                    stop() {
                        clearTimeout(this.coolTimer);
                        this.wanted = false;
                        this.warming = false;
                        audio.pause();
                        this.release();
                        this.emit();
                    },
                    canWarm() {
                        if (this.warmBlocked || !this.cardInView || document.visibilityState !== 'visible') return false;
                        if (navigator.connection && navigator.connection.saveData) return false;
                        if (window.globalAudio && !window.globalAudio.paused) return false;
                        return Date.now() - this.lastActivity < idleMs;
                    },
                    warm() {
                        if (this.active()) return;
                        this.warming = true;
                        this.retries = 0;
                        audio.muted = true;
                        this.connect();
                        this.start();
                    },
                    cool() {
                        if (this.warming && !this.wanted) this.stop();
                    },
                    scheduleCool() {
                        clearTimeout(this.coolTimer);
                        const left = idleMs - (Date.now() - this.lastActivity);
                        this.coolTimer = setTimeout(() => this.warmCheck(), Math.max(left, 0) + 100);
                    },
                    warmCheck() {
                        this.hookPlayer();
                        if (this.wanted) return;
                        if (!this.canWarm()) {
                            this.cool();
                            return;
                        }
                        this.warm();
                        this.scheduleCool();
                    },
                    // The main player and the radio never share the bandwidth.
                    hookPlayer() {
                        if (this.playerHooked || !window.globalAudio) return;
                        this.playerHooked = true;
                        window.globalAudio.addEventListener('play', () => this.warmCheck());
                        window.globalAudio.addEventListener('pause', () => this.warmCheck());
                    },
                    setCardInView(inView) {
                        this.cardInView = inView;
                        this.warmCheck();
                    },
                    reconnect() {
                        if (!this.active()) return;
                        this.clearTimers();
                        this.sounding = false;
                        this.emit();
                        const delay = this.retries === 0 ? 0 : Math.min(1000 * 2 ** (this.retries - 1), 10000);
                        this.retries++;
                        this.retryTimer = setTimeout(() => {
                            if (!this.active()) return;
                            this.connect();
                            this.start();
                        }, delay);
                    },
                };

                audio.addEventListener('playing', () => {
                    if (engine.waitingSince) engine.lagMs += Date.now() - engine.waitingSince;
                    engine.waitingSince = 0;
                    clearTimeout(engine.stallTimer);
                    if (engine.lagMs > maxLagMs) {
                        engine.retries = 0;
                        engine.reconnect();
                        return;
                    }
                    engine.connecting = false;
                    engine.sounding = true;
                    engine.retries = 0;
                    engine.emit();
                });
                audio.addEventListener('waiting', () => {
                    if (!engine.active()) return;
                    if (!engine.connecting && !engine.waitingSince) engine.waitingSince = Date.now();
                    engine.sounding = false;
                    engine.emit();
                    clearTimeout(engine.stallTimer);
                    engine.stallTimer = setTimeout(() => engine.reconnect(), engine.connecting ? connectMs : stallMs);
                });
                audio.addEventListener('error', () => {
                    if (!audio.getAttribute('src')) return;
                    engine.reconnect();
                });
                audio.addEventListener('ended', () => engine.reconnect());
                // Pauses from elsewhere (media keys, the browser) stop the radio,
                // except the ones a reconnect or a dropped stream (which pauses
                // right before `ended`) triggers. A warm stream the browser keeps
                // pausing is not retried.
                audio.addEventListener('pause', () => {
                    if (engine.connecting || !engine.active() || audio.ended || audio.error) return;
                    const listening = engine.wanted;
                    engine.stop();
                    if (listening) {
                        engine.warmCheck();
                    } else {
                        engine.warmBlocked = true;
                    }
                });
                window.addEventListener('online', () => {
                    if (!engine.active()) return;
                    engine.retries = 0;
                    engine.reconnect();
                });
                document.addEventListener('visibilitychange', () => engine.warmCheck());
                setInterval(() => engine.logListening(false), 30000);
                window.addEventListener('pagehide', () => engine.logListening(false));
                // Warm only for someone who is around: an idle page lets the stream go.
                let activityAt = 0;
                const onActivity = () => {
                    const now = Date.now();
                    if (now - activityAt < 1000) return;
                    activityAt = now;
                    engine.lastActivity = now;
                    if (!engine.active()) engine.warmCheck();
                };
                ['pointerdown', 'pointermove', 'keydown', 'touchstart', 'wheel', 'scroll'].forEach((type) => {
                    window.addEventListener(type, onActivity, { passive: true, capture: true });
                });

                window.quranRadioAudio = audio;
                window._quranRadio = engine;
                return engine;
            };

            Alpine.data('quranRadio', () => ({
                engine: null,
                observer: null,
                playing: false,
                loading: false,
                init() {
                    this.engine = window._quranRadioEngine();
                    this.sync({ active: this.engine.wanted, live: this.engine.wanted && this.engine.sounding });
                    if ('IntersectionObserver' in window) {
                        this.observer = new IntersectionObserver(([entry]) => {
                            this.engine.setCardInView(entry.isIntersecting);
                        });
                        this.observer.observe(this.$el);
                    } else {
                        this.engine.setCardInView(true);
                    }
                },
                destroy() {
                    if (this.observer) this.observer.disconnect();
                    this.engine.setCardInView(false);
                },
                sync(state) {
                    this.playing = state.live;
                    this.loading = state.active && !state.live;
                },
                toggle() {
                    if (this.engine.wanted) {
                        this.engine.pause();
                        return;
                    }
                    this.engine.play();
                },
            }));

            // ── Ambient mode (home, phone only) ───────────────────────────────
            // On a phone the nav island and the hero's prayer + calendar chip
            // share the top spot and only one shows: the nav while the visitor
            // is active, the chip once the screen sits idle.
            //  • Activity is a touch, press, key, wheel, page scroll, focus
            //    change or a mouse move of 10px+ (sensor jitter doesn't count).
            //  • The idle wait is shorter while something plays (listening, not
            //    browsing) and never runs while typing, with the nav's search or
            //    menu open, inside an overlay or modal, in a hidden tab, or on a
            //    wider screen; any of those restarts it.
            //  • It learns: waking it within 2.5s of it starting means it came
            //    too soon, so the next wait is 1.5× longer (up to 3×); an idle
            //    spell left alone for over a minute eases it back.
            //  • Touches on the chip itself stay with the chip: they step through
            //    its slides (or use its locate button) and keep it showing. Any
            //    other press on the top bar while idle only brings the nav back,
            //    so it can't hit whatever now sits under the finger.
            Alpine.store('ambient', {
                idle: false,
                chip: null,
                canShow: null,
                lastActive: Date.now(),
                sleptAt: 0,
                patience: 1,
                swallowUntil: 0,
                pointerX: -1,
                pointerY: -1,
                patienceKey: 'mojawad_ambient_patience',
                init() {
                    try {
                        this.patience = Math.min(3, Math.max(1, parseFloat(localStorage.getItem(this.patienceKey)) || 1));
                    } catch (e) {}
                    const active = (e) => { if (!this.onChip(e.target)) this.wake(); };
                    window.addEventListener('pointerdown', (e) => {
                        if (this.onChip(e.target)) return;
                        if (this.idle && this.onTopBar(e.clientX, e.clientY)) this.swallowUntil = Date.now() + 700;
                        this.wake();
                    }, true);
                    window.addEventListener('click', (e) => {
                        if (Date.now() > this.swallowUntil) return;
                        this.swallowUntil = 0;
                        e.preventDefault();
                        e.stopPropagation();
                    }, true);
                    window.addEventListener('pointermove', (e) => {
                        if (e.pointerType !== 'mouse') return active(e);
                        if (Math.hypot(e.clientX - this.pointerX, e.clientY - this.pointerY) < 10) return;
                        this.pointerX = e.clientX;
                        this.pointerY = e.clientY;
                        this.wake();
                    }, { passive: true });
                    window.addEventListener('keydown', active, true);
                    window.addEventListener('focusin', active, true);
                    window.addEventListener('wheel', active, { passive: true });
                    window.addEventListener('scroll', () => this.wake(), { passive: true });
                    document.addEventListener('visibilitychange', () => { if (!document.hidden) this.wake(); });
                    setInterval(() => this.check(), 1000);
                },
                attach(chip, canShow) {
                    this.chip = chip;
                    this.canShow = canShow;
                    this.lastActive = Date.now();
                },
                detach(chip) {
                    if (this.chip !== chip) return;
                    this.wake(true);
                    this.chip = null;
                    this.canShow = null;
                },
                check() {
                    if (!this.allowed()) {
                        if (this.idle) this.wake(true);
                        this.lastActive = Date.now();
                        return;
                    }
                    if (!this.idle && Date.now() - this.lastActive >= this.timeout()) this.sleep();
                },
                allowed() {
                    if (!matchMedia('(max-width: 640px)').matches) return false;
                    if (!this.chip || !this.chip.isConnected || !(this.canShow && this.canShow())) return false;
                    if (document.hidden || document.body.style.overflow === 'hidden') return false;
                    if (document.activeElement && document.activeElement.matches('input, textarea, select, [contenteditable="true"]')) return false;
                    if (document.querySelector('.nav-island.searching')) return false;
                    const shown = (el) => el.getClientRects().length > 0;
                    return ![...document.querySelectorAll('.nav-island .dropdown, .modal-backdrop')].some(shown);
                },
                timeout() {
                    const playing = [...document.querySelectorAll('audio, video')].some((m) => !m.paused)
                        || !!(window.globalAudio && !window.globalAudio.paused)
                        || !!(window._quranRadio && window._quranRadio.wanted);
                    return (playing ? 10000 : 20000) * this.patience;
                },
                onChip(target) {
                    return this.idle && !!this.chip && target instanceof Node && this.chip.contains(target);
                },
                onTopBar(x, y) {
                    return [this.chip, document.querySelector('.nav-island')].some((el) => {
                        if (!el) return false;
                        const r = el.getBoundingClientRect();
                        return x >= r.left - 8 && x <= r.right + 8 && y >= r.top - 8 && y <= r.bottom + 8;
                    });
                },
                sleep() {
                    this.idle = true;
                    this.sleptAt = Date.now();
                    document.documentElement.classList.add('ambient');
                },
                wake(forced = false) {
                    this.lastActive = Date.now();
                    if (!this.idle) return;
                    if (!forced) {
                        const slept = Date.now() - this.sleptAt;
                        if (slept < 2500) this.patience = Math.min(3, this.patience * 1.5);
                        else if (slept > 60000) this.patience = Math.max(1, this.patience * 0.85);
                        try { localStorage.setItem(this.patienceKey, String(this.patience)); } catch (e) {}
                    }
                    this.idle = false;
                    document.documentElement.classList.remove('ambient');
                },
            });

            // ── Next prayer + Hijri calendar chip (home hero) ─────────────────
            // The server sends today's and tomorrow's prayers as epoch ms, plus
            // a timeline of calendar slides (Hijri date, chosen occasions) per
            // part of the day, split at Maghrib. The chip slides through the
            // next prayer and the current part's slides, lingering longer on
            // the prayer, pausing while hovered, focused or in a hidden tab,
            // and locking onto the live countdown in a prayer's final 20
            // minutes. Location comes from the browser timezone, or exact
            // coordinates once shared; it is kept in the prayer_location
            // cookie so later visits render it server-side.
            Alpine.data('prayerCountdown', (state, endpoint) => ({
                prayers: state.prayers || [],
                timeline: state.timeline || [],
                city: state.city,
                location: state.location,
                precise: state.precise,
                ready: state.stored,
                canLocate: false,
                locating: false,
                next: null,
                remaining: 0,
                now: Date.now(),
                index: 0,
                leaving: -1,
                shownAt: Date.now(),
                hovered: false,
                focused: false,
                announce: false,
                timer: null,
                init() {
                    this.tick();
                    this.timer = setInterval(() => this.tick(), 1000);
                    this.detect().finally(() => { this.ready = true; });
                    Alpine.store('ambient').attach(this.$el, () => this.ready && this.count > 0);
                    // On a phone the chip only appears once the screen is idle,
                    // so each appearance opens on the next prayer.
                    this.$watch('$store.ambient.idle', (idle) => {
                        if (!idle) return;
                        this.index = 0;
                        this.leaving = -1;
                        this.shownAt = Date.now();
                    });
                },
                destroy() {
                    clearInterval(this.timer);
                    Alpine.store('ambient').detach(this.$el);
                },
                async detect() {
                    let permission = null;
                    try {
                        permission = (await navigator.permissions.query({ name: 'geolocation' })).state;
                    } catch (e) {}
                    this.canLocate = !!navigator.geolocation && permission !== 'denied';

                    let wanted = this.timezone();
                    if (permission === 'granted' || (permission === null && this.precise)) {
                        const coords = await this.position().catch(() => null);
                        if (coords) wanted += '|' + coords;
                        else if (this.precise) wanted = this.location;
                    }

                    if (!wanted) return;
                    if (wanted === this.location) {
                        this.remember(wanted);
                        return;
                    }
                    await this.load(wanted);
                },
                locate() {
                    if (this.locating) return;
                    this.locating = true;
                    this.position()
                        .then((coords) => this.load(this.timezone() + '|' + coords))
                        .catch((error) => {
                            if (error && error.code === 1) this.canLocate = false;
                        })
                        .finally(() => { this.locating = false; });
                },
                position() {
                    return new Promise((resolve, reject) => {
                        if (!navigator.geolocation) return reject(null);
                        navigator.geolocation.getCurrentPosition(
                            (p) => resolve(p.coords.latitude.toFixed(2) + ',' + p.coords.longitude.toFixed(2)),
                            reject,
                            { maximumAge: 30 * 60000, timeout: 10000 },
                        );
                    });
                },
                timezone() {
                    try {
                        return Intl.DateTimeFormat().resolvedOptions().timeZone || '';
                    } catch (e) {
                        return '';
                    }
                },
                remember(location) {
                    document.cookie = 'prayer_location=' + encodeURIComponent(location) + ';path=/;max-age=31536000;samesite=lax';
                },
                async load(location) {
                    this.remember(location);
                    try {
                        const response = await fetch(endpoint, { headers: { Accept: 'application/json' } });
                        if (!response.ok) return;
                        const data = await response.json();
                        this.prayers = data.prayers;
                        this.timeline = data.timeline || [];
                        this.city = data.city;
                        this.location = data.location;
                        this.precise = data.precise;
                        this.tick();
                    } catch (e) {}
                },
                tick() {
                    const now = Date.now();
                    this.now = now;
                    this.next = this.prayers.find((p) => p.at > now) || null;
                    this.remaining = this.next ? this.next.at - now : 0;

                    if (this.index >= this.count) {
                        this.index = 0;
                        this.leaving = -1;
                        this.shownAt = now;
                    }
                    if (this.hovered || this.focused || document.hidden) {
                        this.shownAt = now;
                    } else if (this.count > 1 && now - this.shownAt >= this.dwell) {
                        this.advance(false);
                    }
                },
                advance(manual) {
                    if (this.count < 2) return;
                    this.leaving = this.index;
                    this.index = (this.index + 1) % this.count;
                    this.shownAt = Date.now();
                    this.announce = manual;
                },
                slideState(position) {
                    if (position === this.index) return 'is-active';
                    return position === this.leaving ? 'is-leaving' : '';
                },
                get dwell() {
                    return this.index === 0 && this.next ? 8000 : 5000;
                },
                get calendar() {
                    if (this.soon) return [];
                    const part = this.timeline.find((s) => s.from <= this.now && this.now < s.until);
                    return part ? part.slides : [];
                },
                get offset() {
                    return this.next ? 1 : 0;
                },
                get count() {
                    return this.offset + this.calendar.length;
                },
                get soon() {
                    return !!this.next && this.remaining < 20 * 60000;
                },
                get countdown() {
                    const total = Math.ceil(this.remaining / 1000);
                    const pad = (n) => String(n).padStart(2, '0');
                    return pad(Math.floor(total / 60)) + ':' + pad(total % 60);
                },
            }));

            // ── "Continue listening" rail (home) ──────────────────────────────
            // Reads window._watchHistory (localStorage for guests, server for
            // signed-in) and shows in-progress tracks, Spotify-style.
            Alpine.data('continueListening', () => ({
                items: [],
                canPrev: false,
                canNext: false,
                load() {
                    this.items = (window._watchHistory || []).filter((i) =>
                        !i.completed && i.position > 5 && (!i.duration || i.position < i.duration - 15)
                    );
                    this.$nextTick(() => {
                        window._paintNowPlaying();
                        this.updateArrows();
                    });
                },
                // The rail scrollbar is hidden, so arrows page through it on
                // desktop. scrollLeft runs negative in RTL, hence Math.abs.
                updateArrows() {
                    const rail = this.$refs.rail;
                    if (!rail) return;
                    const offset = Math.abs(rail.scrollLeft);
                    this.canPrev = offset > 2;
                    this.canNext = offset + rail.clientWidth < rail.scrollWidth - 2;
                },
                scrollRail(step) {
                    const rail = this.$refs.rail;
                    const towardEnd = getComputedStyle(rail).direction === 'rtl' ? -1 : 1;
                    rail.scrollBy({ left: step * towardEnd * rail.clientWidth * 0.85, behavior: 'smooth' });
                },
                init() {
                    // Refreshes are driven by the `tilawa-history-changed` window
                    // event (bound in markup with .window so Alpine auto-cleans it),
                    // which the global livewire:navigated refresh re-fires.
                    window._watchHistoryReady.then(() => this.load());
                    this.load();
                },
                pct(i) {
                    return i.duration ? Math.min(100, Math.round(i.position / i.duration * 100)) : 0;
                },
                play(idx) {
                    const q = this.items;
                    if (q[idx]) window._playerLoad(q[idx], q, idx);
                },
                dismiss(id) {
                    window._dismissWatch(id);
                },
            }));

            // ── Hero Short — server-selected single short overlay ─────────────
            // The server picks the one short this viewer has seen the fewest times
            // (or the currently pinned short). Opens once per day; ?shorts_test=1
            // forces it open every load for development.
            Alpine.data('heroShort', (item) => ({
                item: item || null,
                open: false,
                muted: false,
                recorded: false,
                dailyKey: 'mojawad_short_day',
                testKey: 'mojawad_shorts_test',
                today() {
                    return new Date().toISOString().slice(0, 10);
                },
                // Visit /?shorts_test=1 to force the overlay on every load,
                // or /?shorts_test=0 to turn it back off. Persisted in localStorage.
                testForced() {
                    try {
                        const param = new URLSearchParams(window.location.search).get('shorts_test');
                        if (param === '1') localStorage.setItem(this.testKey, '1');
                        if (param === '0') localStorage.removeItem(this.testKey);
                        return localStorage.getItem(this.testKey) === '1';
                    } catch (e) {
                        return false;
                    }
                },
                init() {
                    if (!this.item) return;
                    if (this.testForced()) {
                        this.openOverlay();
                        return;
                    }
                    try {
                        if (localStorage.getItem(this.dailyKey) === this.today()) return;
                    } catch (e) {}
                    this.openOverlay();
                    try { localStorage.setItem(this.dailyKey, this.today()); } catch (e) {}
                },
                el() {
                    return this.item && this.item.type === 'video' ? this.$refs.video : this.$refs.audio;
                },
                openOverlay() {
                    if (window.globalAudio && !window.globalAudio.paused) window.globalAudio.pause();
                    if (window._quranRadio && window._quranRadio.wanted) window._quranRadio.pause();
                    this.open = true;
                    document.body.style.overflow = 'hidden';
                    this.$nextTick(() => this.show());
                },
                show() {
                    this.$nextTick(() => {
                        const el = this.el();
                        if (!el) return;
                        try { el.load(); } catch (e) {}
                        const start = () => {
                            try { el.currentTime = 0; } catch (e) {}
                            el.muted = false;
                            this.muted = false;
                            el.play().catch(() => {
                                el.muted = true;
                                this.muted = true;
                                el.play().catch(() => {});
                            });
                        };
                        if (el.readyState >= 2) {
                            start();
                        } else {
                            el.addEventListener('canplay', start, { once: true });
                        }
                        // Record the view server-side once per overlay open.
                        if (!this.recorded) {
                            this.recorded = true;
                            const csrf = document.querySelector('meta[name=csrf-token]').content;
                            fetch(`/shorts/${this.item.id}/view`, {
                                method: 'POST',
                                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                            }).catch(() => {});
                        }
                    });
                },
                togglePlay() {
                    const el = this.el();
                    if (!el) return;
                    if (el.paused) {
                        el.play().catch(() => {});
                    } else {
                        el.pause();
                    }
                },
                toggleMute() {
                    this.muted = !this.muted;
                    const el = this.el();
                    if (el) {
                        el.muted = this.muted;
                        if (!this.muted) el.play().catch(() => {});
                    }
                },
                onEnded() {
                    this.close();
                },
                close() {
                    this.open = false;
                    document.body.style.overflow = '';
                    [this.$refs.video, this.$refs.audio].forEach((e) => { if (e) e.pause(); });
                },
            }));
        });
    </script>
    @stack('scripts')
    @livewireScripts
</body>

</html>