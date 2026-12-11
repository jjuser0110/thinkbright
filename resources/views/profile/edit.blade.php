@extends('layouts.app')

@section('title', __('Profile'))

@section('body')
<div class="row">
  <div class="col-lg-7">
    <x-page-header :title="__('Profile')">
      <a href="{{ route('user.change_password') }}" class="btn btn-sm btn-outline-secondary mb-0"><i class="fa-solid fa-lock me-1"></i>{{ __('Change Password') }}</a>
    </x-page-header>
    <x-card>
      <form method="POST" action="{{ route('profile.update') }}">
        @csrf
        <div class="row">
          <div class="col-md-6">
            <x-field :label="__('Username')" for="username">
              <input type="text" id="username" class="form-control" value="{{ $user->username }}" disabled>
            </x-field>
          </div>
          <div class="col-md-6">
            <x-field :label="__('Role')" for="role">
              <input type="text" id="role" class="form-control" value="{{ __(ucfirst($user->role ?? '')) }}" disabled>
            </x-field>
          </div>
          <div class="col-md-6">
            <x-field name="name" :label="__('Name')" required>
              <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $user->name) }}" required>
            </x-field>
          </div>
          <div class="col-md-6">
            <x-field name="email" :label="__('Email')">
              <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ old('email', $user->email) }}">
            </x-field>
          </div>
          <div class="col-md-6">
            <x-field name="contact" :label="__('Contact')">
              <input type="text" class="form-control @error('contact') is-invalid @enderror" id="contact" name="contact" value="{{ old('contact', $user->contact) }}">
            </x-field>
          </div>
          <div class="col-md-6">
            <x-field name="ic" :label="__('IC')">
              <input type="text" class="form-control @error('ic') is-invalid @enderror" id="ic" name="ic" value="{{ old('ic', $user->ic) }}">
            </x-field>
          </div>
        </div>
        <x-form-actions :sticky="false">
          <button type="submit" class="btn bg-gradient-primary mb-0">{{ __('Save') }}</button>
        </x-form-actions>
      </form>
    </x-card>
  </div>
</div>
@endsection
