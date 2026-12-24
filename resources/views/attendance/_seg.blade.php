{{-- Segmented status control (radio version, the list is saved with one Save button).
     Expects $statuses (value => label), $sid (student id), $current (status or null), $prefix (id prefix),
     optional $off (values that cannot be chosen now). --}}
@php $attIcons = ['present' => 'fa-check', 'absent' => 'fa-xmark', 'leave' => 'fa-calendar-minus', 'cancelled' => 'fa-ban']; @endphp
<div class="tb-att-seg" role="group" aria-label="{{ __('Status') }}">
  @foreach ($statuses as $value => $label)
    <input type="radio" class="btn-check" name="status[{{ $sid }}]" id="{{ $prefix }}{{ $sid }}{{ $value }}" value="{{ $value }}" @checked($current === $value) @disabled($current !== $value && in_array($value, $off ?? [], true))>
    <label class="btn tb-att-{{ $value }} mb-0" for="{{ $prefix }}{{ $sid }}{{ $value }}"><i class="fa-solid {{ $attIcons[$value] ?? 'fa-circle' }}" aria-hidden="true"></i>{{ __($label) }}</label>
  @endforeach
</div>
<input type="hidden" name="status[{{ $sid }}]" value="" disabled data-empty>
