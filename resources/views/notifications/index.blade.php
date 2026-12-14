@extends('layouts.app')

@section('title', __('Notifications'))

@section('body')
<x-page-header :subtitle="__('Everything the app has told you.')" :title="__('Notifications')">
  @if (auth()->user()->unreadNotifications()->exists())
    <form method="POST" action="{{ route('notifications.read_all') }}">
      @csrf
      <button type="submit" class="btn btn-sm btn-outline-secondary mb-0"><i class="fa-solid fa-check-double me-1"></i>{{ __('Mark all read') }}</button>
    </form>
  @endif
</x-page-header>
<x-card>
  @if ($notifications->isEmpty())
    <x-empty :message="__('No notifications yet.')" icon="fa-bell" />
  @else
    <ul class="list-group list-group-flush">
      @foreach ($notifications as $n)
        <li class="list-group-item bg-transparent px-0 d-flex justify-content-between align-items-start">
          <a href="{{ route('notifications.open', $n->id) }}" class="text-sm {{ $n->read_at ? 'text-secondary' : 'font-weight-bold text-dark' }}">
            @unless ($n->read_at)<i class="fa-solid fa-circle text-primary me-2" style="font-size:.5rem;vertical-align:middle" title="{{ __('Unread') }}"></i>@endunless
            {{ \App\Support\NotificationText::render($n->data) }}
          </a>
          <span class="text-xs text-secondary text-nowrap ms-3">{{ $n->created_at->diffForHumans() }}</span>
        </li>
      @endforeach
    </ul>
  @endif
  <div class="mt-3">{{ $notifications->links('pagination::bootstrap-5') }}</div>
</x-card>
@endsection
