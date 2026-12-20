{{-- Same form skeleton everywhere (like Add Student): section card on the left, sticky summary with Back / Save on the right.
     Use inside the <form>: <x-form-layout :title="__('Bank')" icon="fa-building-columns" :back="route('bank.index')" :summary="[__('Bank Name') => 'name']"> fields </x-form-layout>
     summary: label => input name; the right card shows what is typed there (plain text, nothing is calculated).
     Optional slots: <x-slot:aside> extra summary lines </x-slot:aside>, <x-slot:after> cards under the first one </x-slot:after>. --}}
@props(['title' => null, 'icon' => null, 'back' => null, 'summary' => [], 'summaryTitle' => null, 'saveLabel' => null, 'aside' => null, 'after' => null])
<div class="row g-4 tb-form-layout">
  <div class="col-lg-8">
    <div class="card">
      @if ($title)
        <div class="tb-card-head"><h2 class="tb-card-title tb-section-title">@if ($icon)<i class="fa-solid {{ \App\Support\Ui::icon($icon) }}"></i>@endif{{ $title }}</h2></div>
      @endif
      <div class="card-body">{{ $slot }}</div>
    </div>
    {{ $after }}
  </div>
  <div class="col-lg-4">
    <div class="card tb-summary-card" data-form-summary>
      <div class="tb-card-head"><h2 class="tb-card-title">{{ $summaryTitle ?? __('Summary') }}</h2></div>
      <div class="card-body">
        @if ($summary)
          <div class="tb-summary text-sm">
            @foreach ($summary as $label => $field)
              <div class="d-flex justify-content-between gap-3"><span class="text-secondary">{{ $label }}</span><strong class="text-end" data-summary-of="{{ $field }}">—</strong></div>
            @endforeach
          </div>
        @endif
        {{ $aside }}
        <div class="d-flex justify-content-end gap-2 mt-4 border-top pt-3">
          @if ($back)<a href="{{ $back }}" class="btn btn-outline-secondary mb-0">{{ __('Back') }}</a>@endif
          <button type="submit" class="btn btn-primary mb-0">{{ $saveLabel ?? __('Save') }}</button>
        </div>
      </div>
    </div>
  </div>
</div>
@once
@push('scripts')
<script>
  // Summary card: show what is in the named inputs of the same form (select = chosen text, tick box = Yes / No).
  document.querySelectorAll('[data-form-summary]').forEach(function (card) {
    var form = card.closest('form');
    if (!form) return;
    var cells = card.querySelectorAll('[data-summary-of]');
    function show() {
      cells.forEach(function (cell) {
        var name = cell.getAttribute('data-summary-of');
        var els = form.querySelectorAll('[name="' + name + '"], [name="' + name + '[]"], [data-summary-name="' + name + '"]');
        var parts = [];
        els.forEach(function (el) {
          if (el.type === 'hidden') return;
          if (el.type === 'checkbox' || el.type === 'radio') {
            if (el.checked) { var l = el.id ? form.querySelector('label[for="' + el.id + '"]') : el.closest('label'); parts.push(el.type === 'radio' || els.length > 1 ? (l ? l.textContent.trim() : el.value) : @json(__('Yes'))); }
            else if (el.type === 'checkbox' && els.length === 1) parts.push(@json(__('No')));
          } else if (el.tagName === 'SELECT') {
            var o = el.options[el.selectedIndex]; if (o && o.value !== '') parts.push(o.text.trim());
          } else if (el.value) parts.push(el.value);
        });
        // A long tick list shows how many are ticked instead of every name.
        cell.textContent = parts.length > 3 && els.length > 1 && els[0].type === 'checkbox' ? @json(__(':n selected')).replace(':n', parts.length) : (parts.length ? parts.join(', ') : '—');
      });
    }
    form.addEventListener('input', show);
    form.addEventListener('change', show);
    show();
  });
</script>
@endpush
@endonce
