{{-- Message box: <x-alert type="success">Saved.</x-alert>; type is success, warning, danger or info --}}
@props(['type' => 'info', 'dismissible' => true])
@php $icons = ['success' => 'fa-circle-check', 'warning' => 'fa-triangle-exclamation', 'danger' => 'fa-circle-exclamation', 'info' => 'fa-circle-info']; @endphp
<div {{ $attributes->merge(['class' => 'alert tb-alert tb-alert-'.$type.($dismissible ? ' alert-dismissible fade show' : '')]) }} role="{{ in_array($type, ['danger', 'warning']) ? 'alert' : 'status' }}">
  <i class="fa-solid {{ $icons[$type] ?? $icons['info'] }} mt-1" aria-hidden="true"></i>
  <div>{{ $slot }}</div>
  @if ($dismissible)
    <button type="button" class="btn-close text-reset" data-bs-dismiss="alert" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
  @endif
</div>
