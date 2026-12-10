{{-- Form field wrapper: label, control (slot), help text and the field's error. <x-field name="email" :label="__('Email')" required> <input ...> </x-field> --}}
@props(['name' => null, 'label' => null, 'for' => null, 'help' => null, 'required' => false])
<div {{ $attributes->merge(['class' => 'tb-field']) }}>
  @if ($label)<label class="form-label {{ $required ? 'tb-required' : '' }}" for="{{ $for ?? $name }}">{{ $label }}</label>@endif
  {{ $slot }}
  @if ($help)<div class="tb-help">{{ $help }}</div>@endif
  @if ($name)
    @error($name)<div class="text-danger text-xs mt-1">{{ $message }}</div>@enderror
  @endif
</div>
