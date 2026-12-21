@extends('layouts.app')

@section('title', __('Banks'))

@section('body')
<x-page-header :subtitle="__('Bank names used for bank accounts and teacher salaries.')" :title="__('Banks')">
  <a href="{{ route('bank.create') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add Bank') }}</a>
</x-page-header>
<x-filter-row table="#example1" />
<div>
  <div class="card">
      <div class="card-body p-3">

        <div class="table-responsive">
            <table id="example1" class="table table-striped align-middle tb-list">
              <thead>
                <tr>
                  <th>{{ __('Name') }}</th>
                  <th class="no-sort text-end">{{ __('Action') }}</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($banks as $bank)
                  <tr>
                    <td>{{ $bank->name ?? "" }}</td>
                    <td class="text-end">
                      <x-actions>
                        <a href="{{ route('bank.edit', $bank) }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"><i class="fas fa-pencil-alt"></i></a>
                        @if(Auth::user()->role == "superadmin")
                          <form method="post" action="{{ route('bank.destroy', $bank) }}" class="d-inline" data-confirm="{{ __('Are you sure you want to delete?') }}">@csrf<button type="submit" class="tb-act-danger" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fas fa-trash-alt"></i></button></form>
                        @endif
                      </x-actions>
                    </td>
                  </tr>
                  @endforeach
              </tbody>
            </table>
        </div>
      </div>
    </div>
</div>

@include('layouts.partials.datatables', ['table' => '#example1', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => -1]]]])
@endsection
<script src="{{ asset('js/jquery-3.4.1.min.js')}}"></script>
<script>
    $(function () {
      
    });
  </script>
