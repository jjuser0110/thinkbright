{{-- Row of filters above a list: <x-filter-bar :action="route(...)"> selects... </x-filter-bar>. Without action it is a plain row. --}}
@props(['action' => null, 'method' => 'GET'])
@if ($action)
  <form method="{{ $method }}" action="{{ $action }}" {{ $attributes->merge(['class' => 'tb-filter-bar']) }}>{{ $slot }}</form>
@else
  <div {{ $attributes->merge(['class' => 'tb-filter-bar']) }}>{{ $slot }}</div>
@endif
