{{-- Branch shown on a page. The superadmin gets a dropdown (same as the top bar); others just see their branch. --}}
@if (\App\Support\BranchContext::canChoose())
  <form method="GET" class="d-inline-flex align-items-center gap-1">
    @foreach (request()->except('branch') as $k => $v)@if (is_scalar($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
    <i class="fa-solid fa-code-branch text-secondary"></i>
    <select name="branch" class="form-select form-select-sm py-0" style="width:auto" onchange="this.form.submit()" aria-label="{{ __('Branch') }}">
      <option value="all">{{ __('All branches') }}</option>
      @foreach (\App\Models\Branch::options() as $b)<option value="{{ $b->id }}" @selected(\App\Support\BranchContext::filterId() === $b->id)>{{ $b->name }}</option>@endforeach
    </select>
  </form>
@else
  <span class="text-sm text-secondary"><i class="fa-solid fa-code-branch me-1"></i>{{ \App\Support\BranchContext::current()?->name }}</span>
@endif
