{{-- One caterer payment's lunches of this month as one row of the expense table; "Show days" opens them for checking. --}}
@php($daysId = 'lunch-days-'.$m['paid']->id)
<tr>
  @allbranches<td>{{ $m['branch']?->name }}</td>@endallbranches
  <td class="text-nowrap" data-order="{{ $m['paid']->paid_on->format('Ymd') }}">{{ $m['paid']->paid_on->format('d M') }}</td>
  <td style="word-break:break-word">
    {{ __('Lunch') }} {{ $m['range'] }} ({{ trans_choice(':count day|:count days', $m['count']) }})
    <button type="button" class="btn btn-sm btn-outline-secondary mb-0 ms-1 py-0 px-2" data-bs-toggle="collapse" data-bs-target="#{{ $daysId }}" aria-expanded="false" aria-controls="{{ $daysId }}">{{ __('Show days') }}</button>
    @if ($m['diff'] != 0.0)<div class="text-xs text-warning">{{ $m['diff'] > 0 ? __('RM :amount more since paid.', ['amount' => $rm($m['diff'])]) : __('RM :amount less since paid.', ['amount' => $rm(-$m['diff'])]) }} {{ __('Undo and pay again to correct it.') }}</div>@endif
    <div class="collapse" id="{{ $daysId }}">
      @foreach ($m['days'] as $d)
        <div class="d-flex justify-content-between gap-3 text-xs py-1 border-bottom">
          <a href="{{ $d->isAuto() ? route('lunch.index', ['date' => $d->lunch_date->toDateString()]) : route('payment.edit', $d) }}">{{ $d->title }}</a>
          <span class="text-nowrap">{{ $rm($d->amount) }}</span>
        </div>
      @endforeach
    </div>
  </td>
  <td><span class="tb-status tb-status-neutral">{{ __('Lunch') }}</span></td>
  <td class="text-end font-weight-bold" style="font-variant-numeric:tabular-nums">{{ $rm($m['amount']) }}</td>
  <td class="text-sm"><x-status tone="success" :label="__('Paid on').' '.$m['paid']->paid_on->format('d M Y').' ('.$m['paid']->paidFrom().')'" /></td>
  <td class="text-nowrap text-end"><a href="{{ route('payment.index', ['month' => $ym, 'tab' => 'lunch']) }}#caterer" class="text-sm" title="{{ __('Made automatically. Change it on its own page.') }}"><i class="fa-solid fa-lock me-1"></i>{{ __('Lunch') }}</a></td>
</tr>
