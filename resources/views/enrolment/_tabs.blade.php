{{-- Daycare > Enrolments: students, today's lunch, today's transport (one bar, same look as the cards). --}}
<div class="card mb-4">
  <div class="card-body p-2">
    <ul class="nav nav-pills p-1 bg-gray-100 border-radius-lg d-inline-flex" role="tablist">
      <li class="nav-item"><a class="nav-link mb-0 px-3 py-1 {{ request()->routeIs('enrolment.*') ? 'active bg-white shadow-sm' : '' }}" href="{{ route('enrolment.index') }}"><i class="fa-solid fa-user-graduate me-1"></i>{{ __('Enrolled students') }}</a></li>
      <li class="nav-item"><a class="nav-link mb-0 px-3 py-1 {{ request()->routeIs('lunch.*') ? 'active bg-white shadow-sm' : '' }}" href="{{ route('lunch.index') }}"><i class="fa-solid fa-utensils me-1"></i>{{ __('Lunch list') }}</a></li>
      <li class="nav-item"><a class="nav-link mb-0 px-3 py-1 {{ request()->routeIs('transport.*') ? 'active bg-white shadow-sm' : '' }}" href="{{ route('transport.daily') }}"><i class="fa-solid fa-van-shuttle me-1"></i>{{ __('Transport list') }}</a></li>
    </ul>
  </div>
</div>
