{{-- Bootstrap modal: <x-modal id="addDriver" :title="__('Add driver')"> body <x-slot:footer> buttons </x-slot:footer></x-modal> --}}
@props(['id', 'title' => null, 'size' => null, 'footer' => null])
<div {{ $attributes->merge(['class' => 'modal fade']) }} id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-title" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered {{ $size ? 'modal-'.$size : '' }}">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title tb-card-title" id="{{ $id }}-title">{{ $title }}</h2>
        <button type="button" class="btn-close text-dark" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body">{{ $slot }}</div>
      @if ($footer)<div class="modal-footer">{{ $footer }}</div>@endif
    </div>
  </div>
</div>
