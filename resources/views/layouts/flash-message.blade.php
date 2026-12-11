{{-- Messages after saving: one look for all four logins. Text passes through __() so it follows the chosen language. --}}
@foreach (['success' => 'success', 'error' => 'danger', 'warning' => 'warning', 'info' => 'info'] as $key => $type)
  @if ($message = Session::get($key))
    <x-alert :type="$type" class="alert-block"><strong>{{ is_string($message) ? __($message) : $message }}</strong></x-alert>
  @endif
@endforeach

@if ($errors->any())
  <x-alert type="danger">
    @foreach ($errors->all() as $error)
      <div>{{ $error }}</div>
    @endforeach
  </x-alert>
@endif
