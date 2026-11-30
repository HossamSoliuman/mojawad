@extends('layouts.admin')
@section('title', $title)
@section('page-title', $title)

@section('topbar-actions')
  @switch($type)
    @case('long_video')
      <a href="{{ route('admin.publishing.production', ['tab' => 'selection']) }}" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> {{ __('Add recitations') }}</a>
      @break
    @case('short')
      <a href="{{ route('admin.clips.index') }}" class="btn btn-primary btn-sm"><i class="fas fa-scissors"></i> {{ __('New short') }}</a>
      @break
    @case('post')
      <a href="{{ route('admin.social.facebook') }}" class="btn btn-primary btn-sm"><i class="fas fa-pen-nib"></i> {{ __('Write a post') }}</a>
      @break
  @endswitch
@endsection

@section('content')
  @if($stage)
    <livewire:admin.content-board :type="$type" :start-stage="$stage" />
  @else
    <livewire:admin.content-board :type="$type" />
  @endif
@endsection
