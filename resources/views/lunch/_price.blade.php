{{-- Price of one lunch or tea break for student $s, who does not pay for it monthly. Shown when ticked. --}}
@php $was = $charges[$service][$s->id] ?? null; @endphp
@if ($canCharge && ($was || ! $s->takes($service)))
  @php $closed = $was && \App\Support\LunchList::billClosed($s->id, $was['month']); @endphp
  <div class="tb-meal-price" @unless ($on) hidden @endunless>
    <span>RM</span>
    <input type="text" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" autocomplete="off" required class="form-control form-control-sm" name="{{ $field }}[{{ $s->id }}]"
      value="{{ old($field.'.'.$s->id, $was ? number_format($was['price'], 2, '.', '') : '') }}" aria-label="{{ __('Price (RM)') }} · {{ $s->name }}" placeholder="{{ __('Price') }}"
      @disabled(! $on) @readonly($closed) title="{{ $closed ? __('This bill is already paid or closed: the price stays.') : __('0 = free') }}">
  </div>
@endif
