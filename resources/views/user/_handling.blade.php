{{-- Handled teachers table. Expects $handled (Commission::handlingSummary), $month, $title and $url (page to reload with ?month=). --}}
@php $rm = fn ($v) => number_format((float) $v, 2); @endphp
<div class="card-header pb-0 d-flex flex-wrap gap-2 justify-content-between align-items-center">
  <h6 class="tb-card-title">{{ $title }}</h6>
  <form method="GET" action="{{ $url }}" class="d-flex gap-2 align-items-center">
    <input type="month" name="month" value="{{ $month->format('Y-m') }}" class="form-control form-control-sm" style="width:auto">
    <button type="submit" class="btn btn-sm btn-outline-secondary mb-0">{{ __('Show') }}</button>
  </form>
</div>
<div class="card-body">
  <p class="text-xs text-secondary">{{ __('Handling commission = :pct% of the teaching commission of each completed lesson.', ['pct' => rtrim(rtrim(number_format(\App\Support\Commission::handlingPercent(), 2), '0'), '.')]) }}</p>
  <div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead>
        <tr>
          <th>{{ __('Teacher') }}</th>
          <th class="text-center">{{ __('Lessons completed') }}</th>
          <th class="text-end">{{ __('Handling per lesson') }}</th>
          <th class="text-end">{{ __('Handling commission') }}</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($handled as $row)
          <tr>
            <td class="text-sm">{{ $row['teacher']->name }}</td>
            <td class="text-sm text-center">{{ $row['lessons'] }}</td>
            <td class="text-sm text-end">{{ $row['per_lesson'] ? 'RM '.collect($row['per_lesson'])->map($rm)->implode(' / ') : '' }}</td>
            <td class="text-sm text-end">RM {{ $rm($row['total']) }}</td>
          </tr>
        @empty
          <tr><td colspan="4" class="text-sm text-secondary">{{ __('Nobody is handled by this person.') }}</td></tr>
        @endforelse
      </tbody>
      @if ($handled->isNotEmpty())
        <tfoot>
          <tr>
            <th>{{ __('Total') }} ({{ $month->format('M Y') }})</th>
            <th class="text-center">{{ $handled->sum('lessons') }}</th>
            <th></th>
            <th class="text-end">RM {{ $rm($handled->sum('total')) }}</th>
          </tr>
        </tfoot>
      @endif
    </table>
  </div>
</div>
