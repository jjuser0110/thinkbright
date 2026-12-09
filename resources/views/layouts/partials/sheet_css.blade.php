{{-- Compact month-sheet table (Monthly Account, Salary): sticky header and name, small amounts, Paid tick. --}}
@once
@push('styles')
<style>
  .tb-bill-wrap { max-height: 70vh; overflow: auto; }
  .tb-bill { border-collapse: separate; border-spacing: 0; font-size: .8rem; }
  .tb-bill th, .tb-bill td { padding: .3rem .35rem !important; white-space: nowrap; vertical-align: middle; border-bottom: 1px solid var(--bs-border-color, #e9ecef); }
  .tb-bill thead th { position: sticky; top: 0; z-index: 3; background: var(--bs-body-bg, #fff); font-size: .7rem; text-transform: uppercase; }
  .tb-bill tfoot td { position: sticky; bottom: 0; z-index: 3; background: var(--bs-body-bg, #fff); font-weight: 700; border-top: 2px solid var(--bs-border-color, #dee2e6); }
  .tb-bill .tb-stick { position: sticky; left: 0; z-index: 2; background: var(--bs-body-bg, #fff); }
  .tb-bill .tb-num { width: 2rem; min-width: 2rem; max-width: 2rem; padding-left: .2rem !important; padding-right: .2rem !important; }
  .tb-bill .tb-stick-2 { left: 2rem; min-width: 11rem; box-shadow: 2px 0 0 var(--bs-border-color, #e9ecef); }
  .tb-bill .tb-amt { display: inline-block; min-width: 3.5rem; text-align: right; font-variant-numeric: tabular-nums; color: inherit; background: none; border: 0; border-bottom: 1px dotted transparent; padding: 0 .1rem; cursor: pointer; }
  .tb-bill .tb-amt:hover, .tb-bill .tb-amt:focus { border-bottom-color: currentColor; color: #3b6fd8; text-decoration: none; }
  .tb-bill .tb-amt.is-empty { color: #c4ccd6; }
  .tb-bill .tb-amt.is-saving { color: #f0ad4e; }
  .tb-bill .tb-amt.is-saved { color: #2f9e6e; }
  .tb-bill .tb-amt.is-error { color: #d9534f; }
  .tb-bill thead .tb-stick, .tb-bill tfoot .tb-stick { z-index: 4; }
  .tb-bill input.tb-remarks { width: 6rem; transition: width .15s; border: 1px solid var(--bs-border-color, #d2d6da); border-radius: .375rem; padding: .15rem .3rem; background: transparent; color: inherit; }
  .tb-bill input:focus { outline: 2px solid #3b6fd8; outline-offset: 0; }
  .tb-bill input.is-saving { border-color: #f0ad4e; }
  .tb-bill input.is-saved { border-color: #2f9e6e; box-shadow: 0 0 0 2px rgba(47,158,110,.25); }
  .tb-bill input.is-error { border-color: #d9534f; box-shadow: 0 0 0 2px rgba(217,83,79,.3); }
  .tb-bill .tb-total { font-weight: 700; text-align: right; min-width: 4.5rem; }
  .tb-bill input.tb-remarks:focus { width: 14rem; } /* wider while typing */
  /* Sent / Paid tick: a rounded box with a grey border, green with a white tick when checked. */
  .tb-bill input.tb-tick {
    -webkit-appearance: none; appearance: none; width: 20px; height: 20px; margin: 0; cursor: pointer;
    border: 2px solid #b8c2cc; border-radius: 6px; background: #fff center / 12px no-repeat;
    vertical-align: middle; transition: background-color .15s, border-color .15s, box-shadow .15s;
  }
  .tb-bill input.tb-tick:hover { border-color: #2dce89; }
  .tb-bill input.tb-tick:focus-visible { outline: none; box-shadow: 0 0 0 3px rgba(45, 206, 137, .3); }
  .tb-bill input.tb-tick:checked {
    border-color: #2dce89; background-color: #2dce89;
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20'%3e%3cpath fill='none' stroke='%23fff' stroke-linecap='round' stroke-linejoin='round' stroke-width='3' d='M5 10.5l3.5 3.5L15 7'/%3e%3c/svg%3e");
  }
  .tb-bill input.tb-tick[data-field="sent"]:checked { border-color: #11cdef; background-color: #11cdef; }
  [data-theme="dark"] .tb-bill input.tb-tick:not(:checked) { background-color: transparent; border-color: #6b7a8f; }
  .tb-bill .tb-when { display: block; font-size: .65rem; color: #8392ab; }
  .tb-bill .tb-into { max-width: 4.5rem; margin: 0 auto; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .tb-bill tr.tb-paid > td.tb-stick { background-color: #c8f7c5 !important; }
  [data-theme="dark"] .tb-bill tr.tb-paid > td.tb-stick { background-color: #14532d !important; }
  .tb-bill .tb-act { background: none; border: none; padding: 0 .25rem; color: inherit; }
</style>
@endpush
@endonce
