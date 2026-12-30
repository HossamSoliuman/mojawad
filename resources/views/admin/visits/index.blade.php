@extends('layouts.admin')
@section('title', \App\Support\VisitText::sectionName($section))
@section('page-title', \App\Support\VisitText::sectionName($section))

@section('content')
  <livewire:admin.visits :section="$section" />
@endsection
