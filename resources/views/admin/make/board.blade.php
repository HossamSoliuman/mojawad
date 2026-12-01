@extends('layouts.admin')
@section('title', $title)
@section('page-title', $title)

@section('topbar-actions')
  @switch($type)
    @case('short')
      <a href="{{ route('admin.clips.index') }}" class="btn btn-primary btn-sm"><i class="fas fa-scissors"></i> {{ __('New short') }}</a>
      @break
    @case('post')
      <a href="{{ route('admin.social.facebook') }}" class="btn btn-primary btn-sm"><i class="fas fa-pen-nib"></i> {{ __('Write a post') }}</a>
      @break
  @endswitch
@endsection

@section('content')
  @if($type === 'long_video')
    <livewire:admin.long-videos />
  @elseif($stage)
    <livewire:admin.content-board :type="$type" :start-stage="$stage" />
  @else
    <livewire:admin.content-board :type="$type" />
  @endif
@endsection
