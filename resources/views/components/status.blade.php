{{-- Status pill, one colour per meaning: <x-status :value="$leave->status" :label="__('Pending')" /> or tone="success" --}}
@props(['value' => null, 'label' => null, 'tone' => null])
@php $text = $slot->isNotEmpty() ? $slot : ($label ?? __(ucfirst(str_replace('_', ' ', (string) $value)))); @endphp
<span {{ $attributes->merge(['class' => 'tb-status tb-status-'.($tone ?? \App\Support\Ui::tone($value))]) }}>{{ $text }}</span>
