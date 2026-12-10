{{-- Gradient icon square, exactly as on the Students page tiles: <x-service-icon service="daycare" /> --}}
@props(['service' => null, 'icon' => null])
<div {{ $attributes->merge(['class' => 'icon icon-shape bg-gradient-primary shadow text-center border-radius-md d-flex align-items-center justify-content-center']) }}><i class="fa-solid {{ $icon ?? \App\Support\Ui::icon($service) }} text-white"></i></div>
