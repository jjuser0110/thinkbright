@extends('layouts.app')

@section('body')
<div>
  <div class="card">
    <div class="card-header pb-0 d-flex justify-content-between align-items-center">
      <h6 class="mb-0">{{ __('Food') }}</h6>
      <a href="{{ route('food.create') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add Food') }}</a>
    </div>
      <div class="card-body p-3">  
      
        <div class="row">
            <table id="example1" class="table table-striped align-middle tb-list">
              <thead>
                <tr>
                  @allbranches<th>{{ __('Branch') }}</th>@endallbranches<th >Date</th>
                  <th >{{ __('What was bought') }}</th>
                  <th >{{ __('Total (RM)') }}</th>
                  <th ></th>
                </tr>
              </thead>
              <tbody>
                @foreach ($food as $c)
                  <tr>
                    @allbranches<td>{{ $c->branch?->name }}</td>@endallbranches
                    <td>{{$c->date_of_food ??""}}</td>
                    <td>{{ $c->itemName() }}</td>
                    <td>{{ number_format((float) $c->total, 2) }}</td>
                    <td>
                      <a style="text-decoration: none; color: inherit;" href="{{ route('food.edit',$c) }}" title="Edit">
                        <i class="fas fa-pencil-alt"></i>
                      </a>
                      &nbsp;&nbsp;
                        <button type="button" style="background: none; padding: 0px; border: none; color: inherit;" onclick="if(confirm('Are you sure you want to delete?')){ window.location.href='{{ route('food.destroy',$c) }}' }"><i class="fas fa-trash-alt"></i></button>
                        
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