@extends('layouts.app')

<style>
  td
  {
  word-break: break-word !important;
  vertical-align: top !important;
  }
  .descriptions{
  word-break: break-word !important;
  vertical-align: top !important;
  }
</style>
@section('body')
<div>
  <div class="card">
    <div class="card-header pb-0 d-flex justify-content-between align-items-center">
      <h6 class="mb-0">{{ __('Payments') }}</h6>
      <a href="{{ route('payment.create') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add Payment') }}</a>
    </div>
      <div class="card-body p-3">  
      
        <div class="row">
          <div class = "table-responsive">
            <table id="example1" class="table table-striped align-middle tb-list">
              <thead>
                <tr>
                  @allbranches<th>{{ __('Branch') }}</th>@endallbranches<th >Month</th>
                  <th >Year</th>
                  <th>{{ __('Category') }}</th>
                  <th >Title</th>
                  <th>Description</th>
                  <th >Amount (RM)</th>
                  <th ></th>
                </tr>
              </thead>
              <tbody>
                @foreach ($payment as $c)
                  <tr>
                    @allbranches<td>{{ $c->branch?->name }}</td>@endallbranches
                    <td>{{$c->month_name ??""}}</td>
                    <td>{{$c->year ??""}}</td>
                    <td>{{ $c->categoryLabel() }}</td>
                    <td>{{$c->title ??""}}</td>
                    <td id="descriptions">{{$c->description ??""}}</td>
                    <td>{{$c->amount ??""}}</td>
                    <td>
                      <a style="text-decoration: none; color: inherit;" href="{{ route('payment.edit',$c) }}" title="Edit">
                        <i class="fas fa-pencil-alt"></i>
                      </a>
                      &nbsp;&nbsp;
                        <button type="button" style="background: none; padding: 0px; border: none; color: inherit;" onclick="if(confirm('Are you sure you want to delete?')){ window.location.href='{{ route('payment.destroy',$c) }}' }"><i class="fas fa-trash-alt"></i></button>
                        
                    </td>
                  </tr>
                  @endforeach
              </tbody>  
            </table>
          </div>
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