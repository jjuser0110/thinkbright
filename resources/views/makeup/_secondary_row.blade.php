{{-- One missed secondary lesson on the Make-up list: the whole class (teacher on leave / cancelled) or one student. --}}
@php $class = $m->secondaryClass; @endphp
@if ($class)
<tr>
  <td>
    <span class="tb-cell-title">{{ $m->isWholeClass() ? __('Whole class (:n students)', ['n' => $class->studentsOn($m->missed_date)->count()]) : $m->student?->name }}</span>
    <span class="tb-cell-sub">@include('layouts.partials.class_tag') {{ $class->subject }} · {{ $class->levelName() }}</span>
  </td>
  <td class="text-sm text-nowrap">{{ $m->missed_date->format('D d M') }} · {{ $class->timeRange() }}<br><span class="text-xs text-secondary">{{ $class->teacher?->name }}</span></td>
  <td class="text-sm">@include('makeup._reason_tag', ['reason' => $m->reason])</td>
  <td class="text-sm">
    @if ($m->plan === 'none')<span class="text-secondary">{{ __('No make-up') }}</span>
      @if ($m->deduct_amount)<br><span class="text-xs text-warning">{{ __('Deduct RM:amount from :month bill', ['amount' => number_format($m->deduct_amount, 2), 'month' => $m->apply_month]) }}{{ $m->isWholeClass() ? ' ('.__('per student').')' : '' }}</span>@endif
    @elseif ($m->plan){{ $m->planLine() }}
    @else<span class="text-secondary">—</span>@endif
    @if ($m->note)<br><span class="text-xs text-secondary">{{ $m->note }}</span>@endif
  </td>
  <td class="text-sm"><span class="tb-pill tb-pill-mu-{{ $m->status }}">{{ $m->statusLabel() }}</span></td>
  <td class="text-end text-nowrap">
    <a href="{{ route('makeup.secondary.edit', $m->id) }}" class="btn btn-sm mb-0 {{ $m->status === 'waiting' ? 'btn-primary' : 'btn-outline-secondary' }}">
      @if ($m->status === 'waiting')<i class="fa-solid fa-plus me-1"></i>@endif{{ $m->status === 'waiting' ? __('Arrange') : __('Change') }}
    </a>
  </td>
</tr>
@endif
