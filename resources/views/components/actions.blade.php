{{-- Row actions: <x-actions><a href="..." title="{{ __('Edit') }}"><x-icon name="edit" /></a></x-actions> --}}
<span {{ $attributes->merge(['class' => 'tb-actions']) }}>{{ $slot }}</span>
