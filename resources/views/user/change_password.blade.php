@extends('layouts.app')

@section('title', __('Change Password'))

@section('body')
<div class="row">
  <div class="col-lg-6 col-md-8">
    <x-page-header :title="__('Change Password')" :subtitle="__('At least 6 characters, different from the current one.')" />
    <x-card>
      <form method="post" action="{{ route('user.changePassword') }}">
        @csrf
        <x-field name="current_password" :label="__('Current password')" required>
          <input type="password" id="current_password" class="form-control @error('current_password') is-invalid @enderror" name="current_password" autocomplete="current-password" required>
        </x-field>
        <x-field name="password" :label="__('New password')" required>
          <input type="password" id="password" class="form-control @error('password') is-invalid @enderror" name="password" autocomplete="new-password" minlength="{{ auth()->user()->isParent() ? 6 : 8 }}" maxlength="100" required>
        </x-field>
        <x-field name="password_confirmation" :label="__('Confirm new password')" required>
          <input type="password" id="password_confirmation" class="form-control @error('password_confirmation') is-invalid @enderror" name="password_confirmation" autocomplete="new-password" required>
        </x-field>
        <x-form-actions :sticky="false">
          <button type="submit" class="btn bg-gradient-primary mb-0">{{ __('Save') }}</button>
        </x-form-actions>
      </form>
    </x-card>
  </div>
</div>
@endsection
