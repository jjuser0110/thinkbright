@extends('layouts.app')

@section('title', __('Monthly account').' · '.$label)

@php
  $rm = fn ($v) => number_format((float) $v, 2);
  // Text a parent can read, one line per bill.
  $message = function ($a) use ($columns, $rm, $label) {
      $parts = [];
      foreach ($columns as $col => $name) {
          if ((float) $a->{$col} != 0) $parts[] = __($name).' RM'.$rm($a->{$col});
      }
      return ($a->student?->name ?? '').' - '.$label.': '.implode(', ', $parts).'. '.__('Total').' RM'.$rm($a->total)
          .($a->paid ? ' ('.__('Paid').')' : ' ('.__('Unpaid').')');
  };
@endphp

@push('styles')
<style>
  .tb-view { width: auto; }
  .tb-view th, .tb-view td { padding: .3rem .6rem !important; font-size: .8rem !important; white-space: nowrap; }
  .tb-view td.num, .tb-view th.num { text-align: right; font-variant-numeric: tabular-nums; }
  .tb-view td a { color: inherit; text-decoration: none; border-bottom: 1px dotted #adb5bd; }
  .tb-view td a:hover { border-bottom-color: currentColor; }
</style>
@endpush

@section('body')
<div class="card">
  <div class="card-header pb-0 d-flex flex-wrap gap-2 justify-content-between align-items-center">
    <h6 class="mb-0">{{ $label }} @allbranches<span class="text-sm text-secondary">· {{ $month->branch?->name }}</span>@endallbranches</h6>
    <div class="d-flex gap-2">
      <button type="button" class="btn btn-sm btn-outline-secondary mb-0" data-copy-table>{{ __('Copy table') }}</button>
      <a href="{{ route('account_month.edit', $month) }}" class="btn btn-sm btn-outline-secondary mb-0">{{ __('Edit grid') }}</a>
    </div>
  </div>
  <div class="card-body">
    <p class="text-xs text-secondary">{{ __('Read only. Click a name or an amount to change it where it comes from, then come back.') }}</p>
    <div class="table-responsive">
      <table class="table tb-view mb-0" id="view-table">
        <thead>
          <tr>
            <th>{{ __('Student') }}</th>
            @foreach ($columns as $name)<th class="num">{{ __($name) }}</th>@endforeach
            <th class="num">{{ __('Total') }}</th>
            <th>{{ __('Status') }}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          @foreach ($accounts as $a)
            <tr>
              <td><a href="{{ $a->student ? route('student.show', $a->student_id) : '#' }}">{{ $a->student?->name ?? '—' }}</a></td>
              @foreach ($columns as $col => $name)
                <td class="num">@if ((float) $a->{$col} != 0)<a href="{{ \App\Http\Controllers\AccountMonthViewController::sourceUrl($col, $a) }}">{{ $rm($a->{$col}) }}</a>@endif</td>
              @endforeach
              <td class="num"><strong>{{ $rm($a->total) }}</strong></td>
              <td>@if ($a->paid)<span class="text-success">{{ __('Paid') }}</span>@else<span class="text-danger">{{ __('Unpaid') }}</span>@endif</td>
              <td><button type="button" class="btn btn-link btn-sm p-0 mb-0" data-copy-text="{{ $message($a) }}">{{ __('Copy message') }}</button></td>
            </tr>
          @endforeach
        </tbody>
        <tfoot>
          <tr>
            <th>{{ __('Total') }}</th>
            @foreach ($columns as $col => $name)<th class="num">{{ $rm($accounts->sum($col)) }}</th>@endforeach
            <th class="num">{{ $rm($accounts->sum('total')) }}</th>
            <th class="text-xs">{{ __('Paid') }} {{ $rm($accounts->whereNotNull('paid')->sum('total')) }}</th>
            <th></th>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>
</div>

<script>
  (function () {
    function copy(text, btn) {
      navigator.clipboard.writeText(text).then(function () {
        var old = btn.textContent; btn.textContent = '✓'; setTimeout(function () { btn.textContent = old; }, 1200);
      });
    }
    document.querySelectorAll('[data-copy-text]').forEach(function (b) {
      b.addEventListener('click', function () { copy(b.getAttribute('data-copy-text'), b); });
    });
    document.querySelector('[data-copy-table]').addEventListener('click', function (e) {
      var rows = Array.from(document.querySelectorAll('#view-table tr')).map(function (tr) {
        return Array.from(tr.children).slice(0, -1).map(function (c) { return c.innerText.trim(); }).join('\t');
      });
      copy(rows.join('\n'), e.target);
    });
  })();
</script>
@endsection
