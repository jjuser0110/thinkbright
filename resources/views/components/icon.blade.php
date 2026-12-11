{{-- Icon by meaning: <x-icon name="edit" /> (see App\Support\Ui::ICONS) --}}
@props(['name'])
<i {{ $attributes->merge(['class' => 'fa-solid '.\App\Support\Ui::icon($name)]) }} aria-hidden="true"></i>
