@extends('layouts.app')
@section('title', __('Saved tilawat'))
@section('content')
<div class="page-hd">
  <div class="wrap">
    <h1><i class="fas fa-bookmark gold"></i> {{ __('Saved tilawat') }}</h1>
    @include('partials.library-tabs')
  </div>
</div>
<div class="wrap" style="padding-bottom:3rem">
  <livewire:saves-list />
</div>
@endsection
