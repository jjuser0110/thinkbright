{{-- Today's head counts (no money). Expects $today: [icon, label, value, link|null] rows. --}}
<div class="card h-100">
  <div class="card-header pb-0">
    <h6 class="mb-0">{{ __('Today') }} <span class="text-sm text-secondary font-weight-normal">· {{ now()->format('d/m/Y') }}</span></h6>
  </div>
  <div class="card-body">
    @foreach ($today as [$icon, $label, $value, $link])
      <div class="d-flex justify-content-between align-items-center text-sm py-1 border-bottom">
        <span><i class="fa-solid {{ $icon }} me-2 text-secondary"></i>{{ $label }}</span>
        @if ($link)<a href="{{ $link }}"><strong>{{ $value }}</strong></a>@else<strong>{{ $value }}</strong>@endif
      </div>
    @endforeach
  </div>
</div>
