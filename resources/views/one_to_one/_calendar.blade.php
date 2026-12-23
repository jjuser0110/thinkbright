{{--
  Shared "pick on calendar" grid for 1-to-1 times (student form, 1-to-1 class form, make-up).
  Include once per page, then call from JS:
    tbCalendar.open({
      teacherId, teacherName, studentId, from: 'YYYY-MM-DD', except: classId, exceptMakeup: id,
      week: false,           // false = weekly pattern (Mon-Sat); true = real dates of one week, with < > to move
      chosen: function () { return { time: 'HH:MM', days: [1, 3], date: 'YYYY-MM-DD' }; },
      pick: function (day, time, date) { ... fill the form ... }   // called on a free cell
    });
--}}
@php($calDays = collect(\App\Models\OneToOneClass::DAYS)->only([1, 2, 3, 4, 5, 6])->map(fn ($d) => __(substr($d, 0, 3)))->all())
<style>
  /* Soft calendar colours (readable text on pale fills). */
  .tb-cal-key { display:inline-block; width:14px; height:12px; border-radius:3px; vertical-align:middle; margin-right:4px; border:1px solid rgba(0,0,0,.08); }
  [data-cal-grid] td { border-color:#e9ecef; }
  .tb-cal-teacher { background:#F1F5F9 !important; color:#475569 !important; box-shadow:none !important; }
  .tb-cal-student { background:#FEF3C7 !important; color:#92400E !important; box-shadow:none !important; }
  .tb-cal-leave { background:#FFE4E6 !important; color:#9F1239 !important; box-shadow:none !important; }
  .tb-cal-free1 { background:#F0FDF4 !important; color:#047857 !important; box-shadow:none !important; }
  .tb-cal-free2 { background:#DCFCE7 !important; color:#047857 !important; box-shadow:none !important; }
  .tb-cal-free3 { background:#BBF7D0 !important; color:#065F46 !important; box-shadow:none !important; }
  .tb-cal-chosen { background:#7c3aed !important; color:#fff !important; box-shadow:none !important; }
  .tb-cal-head { background:#fdf2fa !important; color:#a30a80 !important; font-weight:700; }
  .tb-cal-pending { outline:2px solid #7c3aed; outline-offset:-2px; font-weight:700; }
  .tb-cal-none { background:#FAFAFA !important; color:#94A3B8 !important; box-shadow:none !important; }
  [data-cal-grid] td.tb-free:hover { outline:2px solid #86EFAC; outline-offset:-2px; }
</style>
<div class="modal fade" id="pickCalendar" tabindex="-1" aria-hidden="true" data-busy-url="{{ route('one_to_one.busy') }}">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h6 class="modal-title">{{ __('Pick a free time') }} <span class="text-secondary text-sm" data-cal-teacher></span></h6>
        <div class="form-check form-switch mb-0 ms-3" data-cal-allwrap style="display:none">
          <input class="form-check-input" type="checkbox" id="cal-all" data-cal-all>
          <label class="form-check-label text-sm" for="cal-all">{{ __('See all teachers') }}</label>
        </div>
        <div class="d-flex align-items-center gap-2" data-cal-weeknav style="display:none!important">
          <button type="button" class="btn btn-sm btn-outline-secondary mb-0 px-2" data-cal-prev aria-label="{{ __('Previous week') }}"><i class="fa-solid fa-chevron-left"></i></button>
          <span class="text-sm" data-cal-range></span>
          <button type="button" class="btn btn-sm btn-outline-secondary mb-0 px-2" data-cal-next aria-label="{{ __('Next week') }}"><i class="fa-solid fa-chevron-right"></i></button>
        </div>
        <button type="button" class="btn-close text-dark" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">&times;</button>
      </div>
      <div class="modal-body pt-0">
        <p class="text-xs text-secondary mb-2">
          <span class="tb-cal-key tb-cal-teacher">&nbsp;</span>{{ __('Teacher busy') }}
          <span class="tb-cal-key tb-cal-student ms-3">&nbsp;</span>{{ __('Student busy') }}
          <span class="tb-cal-key tb-cal-leave ms-3">&nbsp;</span>{{ __('On leave') }}
          <span class="tb-cal-key tb-cal-free1 ms-3">&nbsp;</span>{{ __('free') }}
          <span class="tb-cal-key tb-cal-chosen ms-3">&nbsp;</span>{{ __('Chosen') }}
          · <span data-cal-help></span>
        </p>
        <p class="text-sm mb-2" data-cal-summary style="display:none"></p>
        <div class="rounded-3 text-sm text-dark px-3 py-2 mb-2" data-cal-free style="display:none;background:#eaf2fb;border:1px solid #c9dcf2"></div>
        <div class="table-responsive"><table class="table table-sm table-bordered text-center align-middle mb-0" data-cal-grid style="table-layout:fixed;font-size:.75rem"></table></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-sm bg-gradient-primary mb-0" data-bs-dismiss="modal">{{ __('Done') }}</button></div>
    </div>
  </div>
</div>

@push('scripts')
<script>
  window.tbCalendar = (function () {
    var el = document.getElementById('pickCalendar'), grid = el.querySelector('[data-cal-grid]'), nav = el.querySelector('[data-cal-weeknav]');
    var DAYS = {!! json_encode($calDays) !!}, FIRST = 9 * 60, LAST = 21 * 60, LESSON = 90;   // LESSON: minutes (opt.lesson, 120 for secondary)
    var HELP = { weekly: @json(__('Click a free time: each lesson is 1h30. Click more days for the same time.')), week: @json(__('Click a free time on the day of the make-up.')) };
    var opt = null, busy = [], monday = null, pending = null;
    var T = { chosen: @json(__('Chosen')), free: @json(__('free')), freeAt: @json(__('Free teachers at :time:')), none: @json(__('No teacher is free at this time.')), allHelp: @json(__('No teacher chosen: each time shows how many teachers are free. Click one to choose the teacher.')) };
    var allBox = el.querySelector('[data-cal-all]'), freeBox = el.querySelector('[data-cal-free]');
    var mins = function (t) { var p = t.split(':'); return +p[0] * 60 + +p[1]; };
    var hhmm = function (m) { return String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0'); };
    var ymd = function (d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
    var esc = function (s) { return String(s || '').replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
    function dateOf(day) { if (!monday) return null; var d = new Date(monday); d.setDate(d.getDate() + day - 1); return ymd(d); }
    function onCell(b, day) { return opt.week ? b.date === dateOf(day) : b.day === day; }
    function freeTeachers(d, t) {
      return (opt.teachers || []).filter(function (x) {
        return !busy.some(function (b) { return b.teacher_id === x.id && onCell(b, d) && mins(b.start) < t + LESSON && mins(b.end) > t; });
      });
    }
    function draw() {
      var c = opt.chosen() || {}, time = c.time ? mins(c.time) : null;
      // Day columns and time rows of the chosen lesson are highlighted, so the pick is easy to see.
      var pickedDay = function (d) { return time !== null && (opt.week ? c.date === dateOf(d) : (c.days || []).indexOf(d) >= 0); };
      var sum = el.querySelector('[data-cal-summary]'), picked = Object.keys(DAYS).filter(function (d) { return pickedDay(+d); });
      sum.style.display = picked.length ? '' : 'none';
      if (picked.length) sum.innerHTML = '<span class="tb-cal-key tb-cal-chosen">&nbsp;</span><strong>' + esc(T.chosen) + ':</strong> ' +
        esc(picked.map(function (d) { return DAYS[d] + (opt.week ? ' ' + dateOf(+d).split('-').reverse().slice(0, 2).join('/') : ''); }).join(', ') + ' ' + hhmm(time) + '–' + hhmm(time + LESSON) +
          (el.querySelector('[data-cal-teacher]').textContent ? ' ' + el.querySelector('[data-cal-teacher]').textContent : ''));
      var html = '<thead><tr><th style="width:4rem"></th>';
      Object.keys(DAYS).forEach(function (d) {
        var label = DAYS[d];
        if (opt.week) { var p = dateOf(+d).split('-'); label += '<br><span class="font-weight-normal">' + p[2] + '/' + p[1] + '</span>'; }
        html += '<th class="' + (pickedDay(+d) || (pending && pending.day === +d) ? 'tb-cal-head' : '') + '">' + label + '</th>';
      });
      html += '</tr></thead><tbody>';
      for (var t = FIRST; t <= LAST; t += 30) {
        var rowOn = (time !== null && t >= time && t < time + LESSON) || (pending && t >= mins(pending.time) && t < mins(pending.time) + LESSON);
        html += '<tr><th class="' + (rowOn ? 'tb-cal-head' : 'text-secondary') + '">' + hhmm(t) + '</th>';
        Object.keys(DAYS).forEach(function (d) {
          d = +d;
          var here = busy.filter(function (b) { return onCell(b, d) && mins(b.start) <= t && mins(b.end) > t; });
          var clash = busy.filter(function (b) { return onCell(b, d) && mins(b.start) < t + LESSON && mins(b.end) > t; });
          if (opt.all && !here.some(function (b) { return b.who === 'student'; })) {
            var free = freeTeachers(d, t);
            if (time !== null && t >= time && t < time + LESSON && (opt.week ? c.date === dateOf(d) : (c.days || []).indexOf(d) >= 0)) {
              html += '<td class="tb-cal-chosen">' + (t === time ? hhmm(t) + '–' + hhmm(t + LESSON) : '') + '</td>';
            } else if (free.length) {
              var isPending = pending && pending.day === d && t >= mins(pending.time) && t < mins(pending.time) + LESSON;
              html += '<td role="button" class="tb-free tb-cal-free1' + (isPending ? ' tb-cal-pending' : '') + '" data-day="' + d + '" data-time="' + hhmm(t) + '" title="' + esc(free.map(function (x) { return x.name; }).join(', ')) + '">' + free.length + ' ' + T.free + '</td>';
            } else {
              html += '<td class="tb-cal-none">0</td>';
            }
            return;
          }
          if (opt.all) here = here.filter(function (b) { return b.who === 'student'; });
          var isChosen = time !== null && t >= time && t < time + LESSON && (opt.week ? c.date === dateOf(d) : (c.days || []).indexOf(d) >= 0);
          if (here.length) {
            var b = here[0], first = t === FIRST || mins(b.start) > t - 30;
            var cls = b.who === 'teacher' ? 'tb-cal-teacher' : (b.who === 'leave' ? 'tb-cal-leave' : 'tb-cal-student');
            html += '<td class="' + cls + '" title="' + esc(b.start + '–' + b.end + ' ' + b.label) + '">' + (first ? esc(b.label) : '') + '</td>';
          } else if (isChosen) {
            html += '<td class="tb-cal-chosen">' + (t === time ? hhmm(t) + '–' + hhmm(t + LESSON) : '') + '</td>';
          } else if (!clash.length && !opt.readOnly) {
            html += '<td role="button" class="tb-free" data-day="' + d + '" data-time="' + hhmm(t) + '" title="' + hhmm(t) + '–' + hhmm(t + LESSON) + '"></td>';
          } else {
            html += '<td class="tb-cal-none"></td>';
          }
        });
        html += '</tr>';
      }
      grid.innerHTML = html + '</tbody>';
    }
    function load(show) {
      var q = { except_secondary: opt.exceptSecondary || '', all: opt.all ? 1 : 0, teacher_id: opt.teacherId || '', student_id: opt.studentId || '', from: opt.week ? dateOf(1) : (opt.from || ''), except: opt.except || '', except_makeup: opt.exceptMakeup || '', week: opt.week ? 1 : 0 };
      if (opt.week) el.querySelector('[data-cal-range]').textContent = dateOf(1).split('-').reverse().slice(0, 2).join('/') + ' – ' + dateOf(6).split('-').reverse().slice(0, 2).join('/');
      fetch(el.dataset.busyUrl + '?' + new URLSearchParams(q), { headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (data) { busy = data; draw(); if (show) bootstrap.Modal.getOrCreateInstance(el).show(); });
    }
    function setHelp() { el.querySelector('[data-cal-help]').textContent = opt.readOnly ? '' : (opt.all ? T.allHelp : (opt.week ? HELP.week : (opt.help || HELP.weekly))); }
    allBox.addEventListener('change', function () { opt.all = allBox.checked; freeBox.style.display = 'none'; pending = null; setHelp(); load(false); });
    freeBox.addEventListener('click', function (e) {
      var b = e.target.closest('[data-cal-teacher-pick]');
      if (!b) return;
      var id = +b.dataset.calTeacherPick;
      opt.setTeacher(id);
      opt.teacherId = id;
      el.querySelector('[data-cal-teacher]').textContent = '· ' + b.textContent;
      opt.pick(+freeBox.dataset.day, freeBox.dataset.time, opt.week ? dateOf(+freeBox.dataset.day) : null);
      freeBox.style.display = 'none'; pending = null;
      draw();
    });
    function moveWeek(n) { var d = new Date(monday); d.setDate(d.getDate() + 7 * n); monday = d; load(false); }
    el.querySelector('[data-cal-prev]').addEventListener('click', function () { moveWeek(-1); });
    el.querySelector('[data-cal-next]').addEventListener('click', function () { moveWeek(1); });
    grid.addEventListener('click', function (e) {
      var cell = e.target.closest('.tb-free');
      if (!cell) return;
      if (opt.all) {   // choose which free teacher takes this time
        var day = +cell.dataset.day, time = cell.dataset.time, free = freeTeachers(day, mins(time));
        freeBox.style.display = '';
        freeBox.innerHTML = '<strong>' + esc(DAYS[day] + (opt.week ? ' ' + dateOf(day).split('-').reverse().slice(0, 2).join('/') : '') + ' ' + time + '–' + hhmm(mins(time) + LESSON)) + '</strong> · ' + esc(T.freeAt.replace(':time', '')) + ' ' +
          (free.length ? free.map(function (x) { return '<button type="button" class="btn btn-sm btn-white border text-dark mb-0 ms-1" data-cal-teacher-pick="' + x.id + '">' + esc(x.name) + '</button>'; }).join('') : esc(T.none));
        freeBox.dataset.day = day; freeBox.dataset.time = time;
        pending = { day: day, time: time };
        draw();
        return;
      }
      opt.pick(+cell.dataset.day, cell.dataset.time, opt.week ? dateOf(+cell.dataset.day) : null);
      draw();
    });
    return {
      open: function (o) {
        opt = o;
        LESSON = o.lesson || 90;
        el.querySelector('[data-cal-teacher]').textContent = o.teacherName ? '· ' + o.teacherName : '';
        o.all = !o.readOnly && !o.teacherId;
        el.querySelector('[data-cal-allwrap]').style.display = o.teacherId && o.teachers ? '' : 'none';
        allBox.checked = false;
        freeBox.style.display = 'none'; pending = null;
        setHelp();
        nav.style.setProperty('display', o.week ? 'flex' : 'none', 'important');
        if (o.week) {
          var d = o.from ? new Date(o.from + 'T00:00:00') : new Date();
          d.setDate(d.getDate() - ((d.getDay() + 6) % 7));   // back to Monday
          monday = d;
        }
        load(true);
      },
      plus90: function (time) { var m = mins(time) + LESSON; return m < 24 * 60 ? hhmm(m) : ''; },
    };
  })();
</script>
@endpush
