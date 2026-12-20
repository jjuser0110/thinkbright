@extends('layouts.app')

@section('title', $admin->exists ? __('Edit Admin') : __('Add Admin'))

@section('body')
<x-page-header :title="$admin->exists ? __('Edit Admin') : __('Add Admin')" :subtitle="$admin->exists ? $admin->name : null" />
<form method="POST" action="{{ $admin->exists ? route('admin_account.update', $admin->id) : route('admin_account.store') }}" autocomplete="off">
  @csrf
  <x-form-layout :title="__('Login account')" icon="fa-user-shield" :back="route('admin_account.index')"
    :summary="[__('Name') => 'name', __('Username') => 'username', __('Branches') => 'branches', __('Status') => 'is_active']">
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label tb-required" for="name">{{ __('Name') }}</label>
        <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $admin->name) }}" maxlength="255" required autocomplete="off">
        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
      </div>
      <div class="col-md-6">
        <label class="form-label" for="is_active">{{ __('Status') }}</label>
        <select class="form-select" id="is_active" name="is_active">
          <option value="1" @selected(old('is_active', $admin->is_active) == 1)>{{ __('Active') }}</option>
          <option value="0" @selected(old('is_active', $admin->is_active) == 0)>{{ __('Inactive') }}</option>
        </select>
      </div>
      <div class="col-md-6">
        <label class="form-label tb-required" for="username">{{ __('Username') }}</label>
        <input type="text" class="form-control @error('username') is-invalid @enderror" id="username" name="username" value="{{ old('username', $admin->username) }}" maxlength="50" required autocomplete="off">
        @error('username')<div class="invalid-feedback">{{ $message }}</div>@enderror
      </div>
      <div class="col-md-6">
        <x-password-set :editing="$admin->exists" />
      </div>
      <div class="col-12">
        <span class="form-label tb-required d-block">{{ __('Branches') }}</span>
        <div class="d-flex flex-wrap gap-4">
          @foreach ($branches as $b)
            <div class="form-check mb-0">
              <input class="form-check-input" type="checkbox" name="branches[]" value="{{ $b->id }}" id="branch_{{ $b->id }}" @checked(in_array($b->id, array_map('intval', (array) old('branches', $picked)), true))>
              <label class="form-check-label" for="branch_{{ $b->id }}">{{ $b->name }}</label>
            </div>
          @endforeach
        </div>
        @error('branches')<div class="text-danger text-sm mt-1">{{ $message }}</div>@enderror
      </div>
    </div>
  </x-form-layout>
</form>
@endsection
