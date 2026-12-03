@extends('layouts.admin')
@section('title', $title)
@section('page-title', $title)

@section('topbar-actions')
  @switch($type)
    @case('post')
      <button type="button" class="btn btn-primary btn-sm" x-data @click="Livewire.dispatch('posts-new')"><i class="fas fa-pen-nib"></i> {{ __('Write a post') }}</button>
      @break
  @endswitch
@endsection

@section('content')
  @if($type === 'long_video')
    <livewire:admin.long-videos />
  @elseif($type === 'short')
    <livewire:admin.shorts />
  @elseif($type === 'post')
    <livewire:admin.posts />
  @elseif($stage)
    <livewire:admin.content-board :type="$type" :start-stage="$stage" />
  @else
    <livewire:admin.content-board :type="$type" />
  @endif
@endsection
