{{--
  Editing a class: when its teacher, fee or commission % is changed, the first day of the change. Lessons before
  it keep the old teacher and commission (App\Models\ClassTermChange). Params: $class.
--}}
@if ($class->exists && \App\Models\ClassTermChange::ready())
  <div class="col-md-12" id="change-from" hidden>
    <label class="form-label tb-required" for="change_from">{{ __('The change starts from') }}</label>
    <input type="date" class="form-control" id="change_from" name="change_from" max="{{ today()->addDay()->format('Y-m-d') }}"
      value="{{ old('change_from', \App\Models\ClassTermChange::defaultFrom($class)->format('Y-m-d')) }}" required disabled>
    <div class="tb-help">{{ __('Lessons before this day keep the old teacher, fee and commission.') }}</div>
  </div>
  @push('scripts')
  <script>
    (function () {
      var was = @json(['teacher_id' => (float) $class->teacher_id, 'monthly_fee' => (float) $class->monthly_fee, 'commission_percent' => (float) $class->commission_percent]);
      var box = document.getElementById('change-from'), date = document.getElementById('change_from');
      function show() {
        var changed = Object.keys(was).some(function (k) { return (parseFloat(document.getElementById(k).value) || 0) !== was[k]; });
        box.hidden = !changed;
        date.disabled = !changed;
      }
      var later = function () { setTimeout(show, 0); };   // after the fee per lesson has filled the monthly fee
      date.form.addEventListener('input', later);
      date.form.addEventListener('change', later);
      if (window.jQuery) jQuery('#teacher_id').on('change', later);   // select2 does not send a normal change event
      show();
    })();
  </script>
  @endpush
@endif
