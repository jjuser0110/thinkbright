{{-- Row above a table card: search on the left, filters on the right.
     <x-filter-row table="#student-table" :placeholder="__('Search by name...')"> selects / buttons </x-filter-row>
     With table set, the box searches that DataTable (see layouts.partials.datatables). --}}
@props(['table' => null, 'placeholder' => null])
<div {{ $attributes->merge(['class' => 'tb-filter-row no-print']) }}>
  @if ($table)
    <label class="tb-search">
      <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
      <input type="search" class="form-control" data-dt-search="{{ $table }}" placeholder="{{ $placeholder ?? __('Search...') }}" aria-label="{{ __('Search') }}">
    </label>
  @endif
  @if (trim($slot) !== '')
    <div class="tb-filter-row-end">{{ $slot }}</div>
  @endif
</div>
