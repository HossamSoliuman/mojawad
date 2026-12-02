@extends('layouts.admin')
@section('title', __('Short editor'))
@section('page-title', __('Short editor'))

@push('styles')
  @vite('resources/css/short-editor.css')
@endpush

@push('scripts')
  @vite('resources/js/short-editor.js')
@endpush

@section('content')
  <livewire:admin.short-editor :clip="$clip" />
@endsection
