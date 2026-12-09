@extends('layouts.app')

@section('title', __('Teachers handled').' · '.$person->name)

@section('body')
<div class="mb-3"><a href="{{ route('user.index') }}" class="text-sm"><i class="fa-solid fa-arrow-left me-1"></i>{{ __('Teachers') }}</a></div>
<div class="card">
  @include('user._handling', ['title' => __('Teachers handled by :name', ['name' => $person->name]), 'url' => route('user.handling', $person)])
</div>
@endsection
