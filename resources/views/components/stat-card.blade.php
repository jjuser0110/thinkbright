{{-- Number tile: <x-stat-card icon="fa-users" :label="__('Students')" :value="12" :sub="..." :href="route(...)" :active="false" /> --}}
@props(['label', 'value', 'sub' => null, 'href' => null, 'icon' => null, 'active' => false])
@php $tag = $href ? 'a' : 'div'; @endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @if ($active) aria-current="true" @endif @endif {{ $attributes->merge(['class' => 'tb-stat'.($href ? ' tb-stat-link' : '').($active ? ' active' : '')]) }}>
  <div class="tb-stat-head">
    <span class="tb-stat-label">{{ $label }}</span>
    @if ($icon)<span class="tb-stat-icon" aria-hidden="true"><i class="fa-solid {{ \App\Support\Ui::icon($icon) }}"></i></span>@endif
  </div>
  <div class="tb-stat-value">{{ $value }}</div>
  @if ($sub)<div class="tb-stat-sub">{{ $sub }}</div>@endif
  {{ $slot }}
</{{ $tag }}>
