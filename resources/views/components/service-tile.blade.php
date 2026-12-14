{{-- Count tile (same look as x-stat-card): <x-service-tile service="daycare" :label="..." :value="..." :href="..." :active="..." /> --}}
@props(['service' => null, 'icon' => null, 'label', 'value', 'href' => null, 'active' => false])
<x-stat-card :icon="$icon ?? \App\Support\Ui::icon($service)" :label="$label" :value="$value" :href="$href" :active="$active" {{ $attributes->merge(['class' => 'tb-tile']) }} />
