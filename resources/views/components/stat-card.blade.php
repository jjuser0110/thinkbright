{{-- Number tile: <x-stat-card :label="__('Students')" :value="12" :sub="..." :href="route(...)" /> --}}
@props(['label', 'value', 'sub' => null, 'href' => null])
@if ($href)
  <a href="{{ $href }}" {{ $attributes->merge(['class' => 'tb-stat tb-stat-link']) }}>
@else
  <div {{ $attributes->merge(['class' => 'tb-stat']) }}>
@endif
    <div class="tb-stat-label">{{ $label }}</div>
    <div class="tb-stat-value">{{ $value }}</div>
    @if ($sub)<div class="tb-stat-sub">{{ $sub }}</div>@endif
    {{ $slot }}
@if ($href)
  </a>
@else
  </div>
@endif
