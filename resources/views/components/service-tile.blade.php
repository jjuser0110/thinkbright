{{-- Count tile, same markup as the Students page tiles: <x-service-tile service="daycare" :label="..." :value="..." :href="..." :active="..." /> --}}
@props(['service' => null, 'icon' => null, 'label', 'value', 'href' => null, 'active' => false])
@php $tag = $href ? 'a' : 'div'; @endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'tb-tile '.($active ? 'active' : '')]) }} style="flex:1 1 170px;text-decoration:none">
  <div class="card" @if ($active) style="box-shadow:0 0 0 2px #cb0c9f" @endif><div class="card-body p-3 d-flex align-items-center">
    <x-service-icon :service="$service" :icon="$icon" class="me-3" />
    <div><p class="text-sm mb-0 text-secondary">{{ $label }}</p><h5 class="font-weight-bolder mb-0 text-dark">{{ $value }}</h5></div>
  </div></div>
</{{ $tag }}>
