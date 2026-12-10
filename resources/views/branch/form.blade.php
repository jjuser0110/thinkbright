@extends('layouts.app')

@section('title', $branch->exists ? __('Edit Branch') : __('Add Branch'))

@section('body')
<x-page-header :title="$branch->exists ? __('Edit Branch') : __('Add Branch')" :back="$branch->exists ? route('branch.show', $branch) : route('branch.index')" />
<div class="row">
  <div class="col-lg-7">
    <div class="card">
      <div class="card-body">
        <form method="POST" action="{{ $branch->exists ? route('branch.update', $branch) : route('branch.store') }}">
          @csrf
          <div class="row g-3">
            <div class="col-md-8">
              <label class="form-label tb-required" for="name">{{ __('Branch name') }}</label>
              <input type="text" class="form-control" id="name" name="name" value="{{ old('name', $branch->name) }}" required autocomplete="off">
            </div>
            <div class="col-md-4">
              <label class="form-label" for="code">{{ __('Short code') }}</label>
              <input type="text" class="form-control" id="code" name="code" value="{{ old('code', $branch->code) }}" placeholder="{{ __('e.g. PJ') }}" autocomplete="off">
            </div>
            <div class="col-md-12">
              <label class="form-label" for="display_name">{{ __('Business name') }}</label>
              <input type="text" class="form-control" id="display_name" name="display_name" value="{{ old('display_name', $branch->display_name) }}" placeholder="{{ \App\Models\Branch::DEFAULT_DISPLAY_NAME }}" autocomplete="off">
              <div class="form-text">{{ __('Printed on receipts and payslips, and shown at the top of the app. Leave empty to use :name.', ['name' => \App\Models\Branch::DEFAULT_DISPLAY_NAME]) }}</div>
            </div>
            <div class="col-md-12">
              <label class="form-label" for="address">{{ __('Address') }}</label>
              <textarea class="form-control" id="address" name="address" rows="4">{{ old('address', $branch->address) }}</textarea>
              <div class="form-text">{{ __('One line per row, as it should look on the receipt.') }}</div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="phone">{{ __('Phone') }}</label>
              <input type="text" class="form-control" id="phone" name="phone" value="{{ old('phone', $branch->phone) }}" autocomplete="off">
            </div>
            <div class="col-md-6 d-flex align-items-end">
              <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" @checked(old('is_active', $branch->is_active))>
                <label class="form-check-label" for="is_active">{{ __('Active') }}</label>
              </div>
            </div>
          </div>
          <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn bg-gradient-primary mb-0">{{ __('Save') }}</button>
            <a href="{{ $branch->exists ? route('branch.show', $branch) : route('branch.index') }}" class="btn btn-outline-secondary mb-0">{{ __('Back') }}</a>
          </div>
        </form>
        @if ($branch->exists)
          <hr class="horizontal dark my-4">
          <form method="POST" action="{{ route('branch.destroy', $branch) }}" data-confirm="{{ __('Delete this branch?') }}">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-danger mb-0"><i class="fas fa-trash-alt me-1"></i>{{ __('Delete branch') }}</button>
            <div class="form-text">{{ __('Only an empty branch can be deleted. A branch with records can be set to Inactive instead.') }}</div>
          </form>
        @endif
      </div>
    </div>
  </div>
</div>
@endsection
