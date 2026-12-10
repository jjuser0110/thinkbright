@extends('layouts.app')

@section('title', __('Teachers handled').' · '.$person->name)

@section('body')
<x-page-header :title="__('Teachers handled by :name', ['name' => $person->name])" :back="route('user.index')" />
<div class="card">
  @include('user._handling', ['title' => __('Teachers handled by :name', ['name' => $person->name]), 'url' => route('user.handling', $person)])
</div>
@endsection
