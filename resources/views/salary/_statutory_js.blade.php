{{-- tbStatutory({basic: 3000, ...}, config): EPF, SOCSO and EIS while typing. Same sums and table as App\Support\Statutory. --}}
@once
<script>
  // Amounts are plain text boxes: only digits and a dot can be typed.
  document.addEventListener('input', function (e) {
    if (e.target.matches('.tb-num') && /[^0-9.]/.test(e.target.value)) e.target.value = e.target.value.replace(/[^0-9.]/g, '');
  }, true);
  window.tbStatutory = (function () {
    var BANDS = @json(\App\Support\Statutory::BANDS), OFFICIAL = @json(\App\Support\Statutory::DEFAULTS), GROUPS = @json(\App\Support\Statutory::GROUPS);
    var sen = function (v) { return Math.round((+v || 0) * 100); };
    return function (a, c) {
      var bonus = sen(a.extra), usual = sen(a.basic) + sen(a.commission) + sen(a.handling_commission) + sen(a.allowances);
      var w = usual + bonus, epf = [0, 0];
      if (w > 1000) {
        var top = w <= 500000 ? Math.ceil(w / 2000) * 2000 : (w <= 2000000 ? Math.ceil(w / 10000) * 10000 : w);
        epf = [c.epf_employee, usual <= 500000 ? c.epf_employer : c.epf_employer_high].map(function (p) { return Math.ceil(top * sen(p) / 1000000); });
      }
      var s = Math.min(usual + sen(a.overtime), sen(c.ceiling)), socso = [0, 0], sip = [0, 0];
      if (s > 0) {
        var i = BANDS.findIndex(function (b) { return s <= b[0] * 100; }), row = BANDS[i];
        var middle = row ? ((i ? BANDS[i - 1][0] : 0) + row[0]) * 50 : Math.ceil(s / 10000) * 10000 - 5000;
        var amount = function (rate, column) {
          return row && Math.abs(c[rate] - OFFICIAL[rate]) < 0.001 ? row[column] : Math.floor((2 * middle * sen(c[rate]) + 50000) / 100000) * 5 / 100;
        };
        socso = [amount('socso_employee', 2), amount('socso_employer', 1)];
        sip = [amount('sip_employee', 3), amount('sip_employer', 3)];
      }
      var all = { epf: epf, socso: socso, sip: sip }, out = {};
      Object.keys(GROUPS).forEach(function (g) {
        if (c.typed.indexOf(g) !== -1) return;   // 60 or older: typed by hand
        GROUPS[g].forEach(function (field, i) { out[field] = c.on[g] ? all[g][i] : 0; });
      });
      return out;
    };
  })();
</script>
@endonce
