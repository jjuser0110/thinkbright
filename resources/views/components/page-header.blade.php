{{-- Page title row: <x-page-header :title="__('Students')" :subtitle="..." :back="route(...)">actions</x-page-header>
     The page's tab row (App\Support\Ui::tabGroups) is drawn right under the first header on the page. --}}
@props(['title' => null, 'subtitle' => null, 'back' => null, 'crumbs' => []])
<div {{ $attributes->merge(['class' => 'tb-page-header']) }}>
  <div class="tb-page-heading">
    @if ($back || $crumbs)
      <div class="tb-breadcrumb">
        @if ($back)<a href="{{ $back }}"><i class="fa-solid fa-arrow-left me-1"></i>{{ __('Back') }}</a>@endif
        @foreach ($crumbs as $label => $url)
          @if ($back || ! $loop->first) <span class="mx-1">/</span> @endif
          @if ($url)<a href="{{ $url }}">{{ $label }}</a>@else<span>{{ $label }}</span>@endif
        @endforeach
      </div>
    @endif
    @if ($title)<h1 class="tb-page-title">{{ $title }}</h1>@endif
    @if ($subtitle)<p class="tb-page-subtitle">{{ $subtitle }}</p>@endif
  </div>
  @if (trim($slot) !== '')
    <div class="tb-page-actions">{{ $slot }}</div>
  @endif
</div>
@once
  <x-page-tabs :tabs="\App\Support\Ui::currentTabs(auth()->user())" class="no-print" />
@endonce
