{{-- Why the lesson was missed, as a small coloured tag (Teacher leave / Student leave / Absent / Cancelled). Expects $reason. --}}
@php [$label, $colour] = \App\Models\MakeupLesson::REASON_TAGS[$reason] ?? [$reason, 'bg-gradient-secondary']; @endphp
<span class="badge {{ $colour }}">{{ __($label) }}</span>
