@extends('layouts.admin')
@section('title', __('Home'))
@section('page-title', __('Home'))

@section('topbar-actions')
  <a href="{{ route('admin.studio.index') }}" class="btn btn-ghost btn-sm"><i class="fas fa-download"></i> {{ __('Import') }}</a>
  <a href="{{ route('admin.review') }}" class="btn btn-primary btn-sm"><i class="fas fa-eye"></i> {{ __('Review') }}</a>
@endsection

@section('content')
@php($tz = \App\Livewire\Admin\ContentBoard::scheduleTimezone())

<div class="hm">

  {{-- Site at a glance --}}
  <section class="hm-kpis">
    <a href="{{ route('admin.tilawat.index') }}" class="hm-kpi">
      <i class="fas fa-music"></i>
      <strong>{{ number_format($site['live_recitations']) }}</strong>
      <span>{{ __('Recitations live') }}</span>
    </a>
    <a href="{{ route('admin.reports') }}" class="hm-kpi">
      <i class="fas fa-headphones"></i>
      <strong>{{ number_format($site['listens']) }}</strong>
      <span>{{ __('Listens') }}</span>
    </a>
    <a href="{{ route('admin.reports') }}" class="hm-kpi">
      <i class="fas fa-download"></i>
      <strong>{{ number_format($site['downloads_7d']) }}</strong>
      <span>{{ __('Downloads this week') }}</span>
    </a>
    <a href="{{ route('admin.reports') }}" class="hm-kpi">
      <i class="fas fa-heart"></i>
      <strong>{{ number_format($site['likes_7d']) }}</strong>
      <span>{{ __('Likes this week') }}</span>
    </a>
  </section>

  {{-- Pipeline per content type --}}
  <section class="hm-pipes">
    @foreach($pipeline as $type => $stages)
      <a href="{{ route(\App\Models\ContentItem::boardRoute($type)) }}" class="hm-pipe">
        <header>
          <i class="{{ \App\Models\ContentItem::TYPE_ICONS[$type] }}"></i>
          <h2>{{ match ($type) { 'long_video' => __('Long videos'), 'short' => __('Shorts'), default => __('Posts') } }}</h2>
        </header>
        <ol class="hm-stages">
          @foreach($stages as $stage => $count)
            <li class="hm-stage hm-stage--{{ $stage }} {{ $count === 0 ? 'is-empty' : '' }}">
              <strong>{{ $count }}</strong>
              <span>{{ \App\Models\ContentItem::stageName($stage) }}</span>
            </li>
          @endforeach
        </ol>
      </a>
    @endforeach
  </section>

  <div class="hm-cols">
    {{-- Needs you --}}
    <section class="hm-card">
      <header class="hm-card-head">
        <h2><i class="fas fa-eye"></i> {{ __('Waiting for your review') }}</h2>
        <a href="{{ route('admin.review') }}">{{ __('See all') }}</a>
      </header>
      @forelse($needsReview as $item)
        <a href="{{ $item->boardUrl() }}" class="hm-row">
          <span class="hm-row-thumb hm-row-thumb--{{ $item->type }}">
            @if($thumb = $item->thumbnailUrl())<img src="{{ $thumb }}" alt="" loading="lazy">@else<i class="{{ \App\Models\ContentItem::TYPE_ICONS[$item->type] }}"></i>@endif
          </span>
          <span class="hm-row-main">
            <strong>{{ $item->title ?: __('Untitled') }}</strong>
            <span>{{ $item->typeLabel() }}@if($item->qari) · {{ $item->qari->name }}@endif</span>
          </span>
        </a>
      @empty
        <p class="hm-empty">{{ __('Nothing waits for review.') }}</p>
      @endforelse
      @if($site['pending_recitations'] > 0)
        <a href="{{ route('admin.tilawat.index', ['status' => 'pending']) }}" class="hm-note">
          <i class="fas fa-music"></i> {{ __('Recitations waiting for approval: :count', ['count' => $site['pending_recitations']]) }}
        </a>
      @endif
    </section>

    {{-- Going out next --}}
    <section class="hm-card">
      <header class="hm-card-head">
        <h2><i class="fas fa-calendar-check"></i> {{ __('Going out next') }}</h2>
        @if(Route::has('admin.calendar'))<a href="{{ route('admin.calendar') }}">{{ __('Calendar') }}</a>@endif
      </header>
      @forelse($upcoming as $delivery)
        @php($item = $delivery->contentItem)
        <a href="{{ $item?->boardUrl() }}" class="hm-row">
          <span class="hm-when">
            <strong>{{ $delivery->goesOutAt()->timezone($tz)->translatedFormat('D') }}</strong>
            <span>{{ $delivery->goesOutAt()->timezone($tz)->format('H:i') }}</span>
          </span>
          <span class="hm-row-main">
            <strong>{{ $item?->title ?: __('Untitled') }}</strong>
            <span><i class="{{ \App\Models\Channel::ICONS[$delivery->channel] ?? 'fa-solid fa-share-nodes' }}"></i> {{ $item?->typeLabel() }}</span>
          </span>
        </a>
      @empty
        <p class="hm-empty">{{ __('Nothing is booked yet.') }}</p>
      @endforelse
    </section>
  </div>

  <div class="hm-cols">
    {{-- Failed --}}
    <section class="hm-card {{ $failed->isNotEmpty() ? 'hm-card--alert' : '' }}">
      <header class="hm-card-head">
        <h2><i class="fas fa-triangle-exclamation"></i> {{ __('Failed') }}</h2>
      </header>
      @forelse($failed as $item)
        <a href="{{ $item->boardUrl() }}" class="hm-row">
          <span class="hm-row-thumb hm-row-thumb--{{ $item->type }}"><i class="{{ \App\Models\ContentItem::TYPE_ICONS[$item->type] }}"></i></span>
          <span class="hm-row-main">
            <strong>{{ $item->title ?: __('Untitled') }}</strong>
            <span>{{ $item->typeLabel() }} · {{ $item->stage_changed_at?->diffForHumans() }}</span>
          </span>
        </a>
      @empty
        <p class="hm-empty">{{ __('Nothing failed.') }}</p>
      @endforelse
    </section>

    {{-- Channels --}}
    <section class="hm-card">
      <header class="hm-card-head">
        <h2><i class="fas fa-satellite-dish"></i> {{ __('Channels') }}</h2>
        @if(Route::has('admin.channels'))<a href="{{ route('admin.channels') }}">{{ __('Manage') }}</a>@endif
      </header>
      <ul class="hm-channels">
        @foreach($channels as $channel)
          <li>
            <i class="{{ $channel->icon() }}"></i>
            <span>{{ $channel->name }}</span>
            <strong>{{ $channel->posted_30d }}</strong>
            <small>{{ __('posts in 30 days') }}</small>
          </li>
        @endforeach
      </ul>
    </section>
  </div>
</div>
@endsection
