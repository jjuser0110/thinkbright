@extends('layouts.app')

@section('body')
<div>
  <div class="card">
    <div class="card-header pb-0 d-flex justify-content-between align-items-center">
      <h6 class="mb-0">{{ __('Monthly Account') }}</h6>
      <a href="{{ route('account_month.create') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add Account Month') }}</a>
    </div>
      <div class="card-body p-3">  
      
        <div class="row">
            <table id="example1" class="table table-striped align-middle tb-list">
              <thead>
                <tr>
                  @allbranches<th >{{ __('Branch') }}</th>@endallbranches
                  <th >Month</th>
                  <th >Year</th>
                  <th >Total (RM)</th>
                  <th >Paid (RM)</th>
                  
                  @if(Auth::user()->role=='superadmin')
                  <!--<th >Extra (RM)</th>-->
                  <!--<th >Payment (RM)</th>-->
                  <!--<th >Food (RM)</th>-->
                  <!--<th >Salary (RM)</th>-->
                  <th >Outstanding (RM)</th>
                  @endif
                  <th ></th>
                </tr>
              </thead>
              <tbody>
                @foreach ($account_month as $c)
                  <tr>
                    @allbranches<td>{{ $c->branch?->name }}</td>@endallbranches
                    <td>{{$c->month_name ??""}}</td>
                    <td>{{$c->year ??""}}</td>
                    <td>{{$c->total ??""}}</td>
                    <td>{{$c->paid ??""}}</td>
                    
                  @if(Auth::user()->role=='superadmin')
                    <!--<td>{{$c->extra_received ??""}}</td>-->
                    <!--<td>{{$c->payment ??""}}</td>-->
                    <!--<td>{{$c->food ??""}}</td>-->
                    <!--<td>{{$c->salary ??""}}</td>-->
                    <td>{{$c->outstanding ??""}}</td>
                    @endif
                    <td>
                      <a style="text-decoration: none; color: inherit;" href="{{ route('account_month.sync',$c) }}" >
                      <i class="fa fa-refresh"></i>
                      </a>
                      &nbsp;&nbsp;
                      <a style="text-decoration: none; color: inherit;" href="{{ route('account_month.edit',$c) }}" title="Edit">
                        <i class="fas fa-pencil-alt"></i>
                      </a>
                      &nbsp;&nbsp;
                        <button type="button" style="background: none; padding: 0px; border: none; color: inherit;" onclick="if(confirm('Are you sure you want to delete?')){ window.location.href='{{ route('account_month.destroy',$c) }}' }"><i class="fas fa-trash-alt"></i></button>
                        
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