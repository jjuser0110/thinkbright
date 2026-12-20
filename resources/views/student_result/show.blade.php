@extends('layouts.app')

@section('title', $student->displayName().' · '.__('Student results'))

@section('body')
<x-page-header :title="$student->name" :subtitle="collect([$student->c_name, $student->level ? __('Year').' '.$student->level : null, $student->school?->name])->filter()->implode(' · ')">
  <a href="{{ route('student_result.index') }}" class="btn btn-sm btn-outline-secondary mb-0">{{ __('Back') }}</a>
  <a href="{{ route('student_result.create', $student) }}" class="btn btn-sm btn-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add result') }}</a>
</x-page-header>

<div class="card">
  <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Student results') }}</h2></div>
  <div class="card-body p-0">@include('student_result._table')</div>
</div>
@endsection
