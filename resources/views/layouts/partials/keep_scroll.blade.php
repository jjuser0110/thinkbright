{{--
  A list with filters / one-tap buttons that load the page again: stay at the same place instead of jumping to
  the top. Include it after the page's datatables (they change the height of the list).
--}}
@push('styles')
  <script>
    // Coming back from a filter or a button: show the page only once it is at the right place (no jump to be seen).
    try {
      if (sessionStorage.getItem('keepScroll:' + location.pathname) !== null) {
        document.documentElement.style.visibility = 'hidden';
        setTimeout(function () { document.documentElement.style.visibility = ''; }, 1500);   // never left hidden
      }
    } catch (e) {}
  </script>
@endpush
@push('scripts')
  <script>
    $(function () {
      var key = 'keepScroll:' + location.pathname;
      // The theme scrolls .main-content, not always the window: keep whichever one moved.
      var main = document.querySelector('.main-content');
      function save() { try { sessionStorage.setItem(key, String(Math.max(window.scrollY, main ? main.scrollTop : 0))); } catch (e) {} }
      // A filter that sends its form by itself (form.submit()) fires no submit event, so its change is watched too.
      document.addEventListener('submit', save, true);
      document.addEventListener('change', function (e) { if (e.target.matches('.tb-filter-row form select, .tb-filter-row form input')) save(); }, true);
      try {
        var y = sessionStorage.getItem(key);
        sessionStorage.removeItem(key);
        if (y !== null) {
          if (location.hash) history.replaceState(null, '', location.pathname + location.search);   // else the browser goes to that row
          window.scrollTo(0, parseInt(y, 10) || 0);
          if (main) main.scrollTop = parseInt(y, 10) || 0;
        }
      } catch (e) {}
      document.documentElement.style.visibility = '';
    });
  </script>
@endpush
