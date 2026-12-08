{{-- <option>s for a driver or teacher. Expects $drivers, $teachers, $selected ("d1" / "t2" / null). --}}
<optgroup label="{{ __('Drivers') }}">
  @foreach ($drivers as $d)
    <option value="d{{ $d->id }}" @selected($selected === 'd'.$d->id)>{{ $d->name }}</option>
  @endforeach
</optgroup>
<optgroup label="{{ __('Teachers') }}">
  @foreach ($teachers as $t)
    <option value="t{{ $t->id }}" @selected($selected === 't'.$t->id)>{{ $t->name }}</option>
  @endforeach
</optgroup>
