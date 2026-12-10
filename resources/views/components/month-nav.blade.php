{{-- Previous / next month: <x-month-nav :label="$month->format('F Y')" :prev="route(..., ['month' => ...])" :next="..." /> --}}
@props(['label', 'prev' => null, 'next' => null])
<div {{ $attributes->merge(['class' => 'tb-month-nav']) }}>
  @if ($prev)<a href="{{ $prev }}" class="btn btn-sm btn-outline-secondary" aria-label="{{ __('Previous') }}"><i class="fa-solid fa-chevron-left"></i></a>@endif
  <span class="tb-month-label">{{ $label }}</span>
  @if ($next)<a href="{{ $next }}" class="btn btn-sm btn-outline-secondary" aria-label="{{ __('Next') }}"><i class="fa-solid fa-chevron-right"></i></a>@endif
  {{ $slot }}
</div>
