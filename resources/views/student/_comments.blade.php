{{-- Teacher comments (monthly) and notes (any time): last 12 months, or all with ?older_comments=1. Expects $comments (items), $olderComments. --}}
<div class="card mb-4">
  <div class="card-header pb-0"><h6 class="tb-card-title">{{ __('Teacher comments') }}</h6></div>
  <div class="card-body" style="max-height:420px;overflow-y:auto">
    @forelse ($comments as $c)
      <div class="mb-3">
        <p class="text-xs text-secondary mb-1">
          @if ($c['kind'] === 'note')<i class="fa-solid fa-note-sticky me-1"></i>@else<i class="fa-solid fa-calendar me-1"></i>@endif
          {{ $c['label'] }} · {{ $c['teacher'] }}
        </p>
        <p class="text-sm mb-0" style="white-space:pre-line">{{ $c['text'] }}</p>
      </div>
    @empty
      <x-empty :message="__('No comments yet.')" icon="comments" class="py-3" />
    @endforelse
    @if ($olderComments)
      <a href="{{ request()->fullUrlWithQuery(['older_comments' => 1]) }}" class="text-sm">{{ __('Show older comments') }} →</a>
    @endif
  </div>
</div>
