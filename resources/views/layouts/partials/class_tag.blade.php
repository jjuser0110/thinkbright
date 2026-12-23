{{-- Small coloured tag in front of a lesson: "1-to-1" (green) or "Secondary" (purple), same colours as the Students page icons. Expects $class. --}}
@php $sec = $class instanceof \App\Models\SecondaryClass; $key = $sec ? 'secondary' : 'one_to_one'; @endphp
<span class="tb-class-tag tb-svc-{{ $key }} is-on"><i class="fa-solid {{ \App\Support\Ui::icon($key) }}"></i>{{ $sec ? __('Secondary') : __('1-to-1') }}</span>
