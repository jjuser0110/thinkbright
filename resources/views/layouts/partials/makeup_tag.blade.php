{{-- After the class tag: "Cover · Ben" or "Make-up" when a secondary lesson is covered or is a whole-class make-up day. Expects $makeup (or null). --}}
@if (! empty($makeup))
  <span class="badge {{ $makeup->plan === 'cover' ? 'bg-gradient-info' : 'bg-gradient-primary' }} ms-1">{{ $makeup->plan === 'cover' ? __('Cover').' · '.$makeup->teacher?->name : __('Make-up') }}</span>
@endif
