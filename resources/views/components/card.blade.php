{{-- Card with an optional title row: <x-card :title="__('Bills')"><x-slot:actions>...</x-slot:actions> body </x-card> --}}
@props(['title' => null, 'actions' => null, 'flush' => false])
<div {{ $attributes->merge(['class' => 'card mb-4']) }}>
  @if ($title || $actions)
    <div class="tb-card-head">
      @if ($title)<h2 class="tb-card-title">{{ $title }}</h2>@endif
      @if ($actions)<div class="d-flex flex-wrap gap-2 align-items-center">{{ $actions }}</div>@endif
    </div>
  @endif
  <div class="card-body {{ $flush ? 'px-0 pb-2' : 'p-3' }}">{{ $slot }}</div>
</div>
