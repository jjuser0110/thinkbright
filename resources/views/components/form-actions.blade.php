{{-- Save / cancel row at the bottom of a form, stays in view on long forms. --}}
@props(['sticky' => true])
<div {{ $attributes->merge(['class' => $sticky ? 'tb-form-actions' : 'd-flex flex-wrap gap-2 justify-content-end mt-3']) }}>{{ $slot }}</div>
