@extends('layouts.admin')
@section('title', $tilawa->title_ar)
@section('page-title', __('Recitation tree'))

@section('content')
  <livewire:admin.recitation-tree :tilawa="$tilawa" />
@endsection
