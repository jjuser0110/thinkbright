{{-- Empty list message: <x-empty :message="__('No records yet.')" icon="students" /> --}}
@props(['message' => null, 'icon' => 'fa-inbox'])
<div {{ $attributes->merge(['class' => 'tb-empty']) }}>
  <i class="fa-solid {{ \App\Support\Ui::icon($icon, 'fa-inbox') }}" aria-hidden="true"></i>
  <div>{{ $message ?? __('No records yet.') }}</div>
  {{ $slot }}
</div>
