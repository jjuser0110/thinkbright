{{-- Tab row: <x-page-tabs :tabs="[['label' => 'Today', 'url' => ..., 'active' => true], ...]" /> --}}
@props(['tabs' => []])
@if (count($tabs) > 1)
  <nav {{ $attributes->merge(['class' => 'tb-page-tabs']) }} aria-label="{{ __('Page sections') }}">
    @foreach ($tabs as $tab)
      <a href="{{ $tab['url'] ?? route($tab['route']) }}" class="{{ ! empty($tab['active']) ? 'active' : '' }}" @if (! empty($tab['active'])) aria-current="page" @endif>{{ __($tab['label']) }}</a>
    @endforeach
  </nav>
@endif
