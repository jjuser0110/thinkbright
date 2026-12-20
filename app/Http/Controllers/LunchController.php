<?php

namespace App\Http\Controllers;

use App\Models\LunchDay;
use App\Models\Student;
use App\Models\User;
use App\Support\LunchList;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Admin: the day's lunch list (students paid through Bath & Lunch or Lunch, teachers free) and its cost. */
class LunchController extends Controller
{
    public function index(Request $request)
    {
        LunchList::autoFill();
        $date = Carbon::parse($request->query('date') ?: today())->startOfDay();
        $day = LunchList::forDate($date);
        $suggested = LunchList::suggested($date);
        // After an error the form shows what was ticked and typed.
        $typed = $request->session()->hasOldInput('date');
        $picked = fn (string $field, $ids) => $typed ? collect(old($field, []))->map(fn ($id) => (int) $id) : $ids;
        $tea = LunchList::tea($date);

        return view('lunch.index', [
            'date' => $date,
            'day' => $day,
            'students' => Student::active()->orderBy('name')->get(),
            'teachers' => User::teachers()->where('is_active', 1)->orderBy('name')->get(['id', 'name']),
            'pickedStudents' => $picked('student_ids', $day ? collect($day->student_ids) : $suggested['students']->pluck('id')),
            'pickedTeachers' => $picked('teacher_ids', $day ? collect($day->teacher_ids) : $suggested['teachers']->pluck('id')),
            'teaPicked' => $picked('tea_student_ids', $tea['students']->pluck('id')),
            'teaTeachers' => $picked('tea_teacher_ids', $tea['teachers']->pluck('id')),
            'canCharge' => LunchDay::recordsCharges(),
            'charges' => (LunchDay::recordsCharges() ? $day?->charges : null) ?? [],
            'price' => $day?->price_per_set ?? LunchDay::pricePerSet(),
            // Lines to show: this day's, else last time's items (sets left empty), else one empty line.
            'lines' => $day ? $day->lines() : $this->lastItems(),
            'itemNames' => LunchDay::whereNotNull('items')->orderByDesc('date')->take(60)->get()->flatMap(fn ($d) => array_column($d->items, 'name'))->unique()->values(),
            // The usual list for this date (to tag each name Regular / Added / Cancelled), and Mon-Fri of its week.
            'tea' => $tea,
            'baths' => LunchList::careFor($date)['bath'],
            'tab' => self::tab(old('tab') ?? $request->query('tab')),
            'teaTicks' => LunchDay::recordsTea(),
            'usualStudents' => $suggested['students']->pluck('id'),
            'weekDays' => $this->weekStrip($date),
        ]);
    }

    /** Mon-Fri of the week of $date: count eating, and how many were added / cancelled against the usual list. */
    private function weekStrip(Carbon $date): array
    {
        $monday = $date->copy()->startOfWeek(Carbon::MONDAY);
        $out = [];
        for ($i = 0; $i < 5; $i++) {
            $d = $monday->copy()->addDays($i);
            $people = LunchList::people($d);
            $usual = LunchList::suggested($d)['students']->pluck('id');
            $eating = $people['students']->pluck('id');
            $out[] = ['date' => $d, 'count' => $people['count'], 'students' => $eating->count(), 'tea' => LunchList::tea($d)['count'], 'bath' => LunchList::careFor($d)['bath']->count(),
                'added' => $people['saved'] ? $eating->diff($usual)->count() : 0,
                'cancelled' => $people['saved'] ? $usual->diff($eating)->count() : 0];
        }

        return $out;
    }

    /** Mon-Fri of one week: how many eat each day and who (the list for the cook). ?day= shows one day only. */
    public function week(Request $request)
    {
        LunchList::autoFill();
        $monday = \App\Support\WeekTimetable::monday($request->query('week'));
        $days = collect(range(0, 4))->mapWithKeys(function ($i) use ($monday) {
            $date = $monday->copy()->addDays($i);

            return [$date->toDateString() => ['date' => $date, 'tea' => LunchList::tea($date), 'baths' => LunchList::careFor($date)['bath']] + LunchList::people($date)];
        });
        $only = $request->query('day');

        return view('lunch.week', [
            'weekStart' => $monday,
            'tab' => self::tab($request->query('tab')),
            'days' => $days,
            'only' => $only && $days->has($only) ? $only : null,
        ]);
    }

    /** The three lists of a day: lunch (ticked, costs money), tea break (ticked), bath (to look at only). */
    private static function tab(mixed $tab): string
    {
        return in_array($tab, ['tea', 'bath'], true) ? $tab : 'lunch';
    }

    private function lastItems(): array
    {
        $last = LunchDay::whereNotNull('items')->orderByDesc('date')->first();

        return $last ? array_map(fn ($l) => ['name' => $l['name'], 'sets' => null, 'price' => $l['price']], $last->items) : [['name' => '', 'sets' => null, 'price' => null]];
    }

    /** Switch the automatic school-day lunch on or off. */
    public function auto(Request $request)
    {
        \App\Models\Setting::set('lunch_auto', $request->boolean('lunch_auto') ? 1 : 0);

        return back()->with('success', __('Saved.'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'student_ids' => ['array'], 'student_ids.*' => ['integer'],
            'teacher_ids' => ['array'], 'teacher_ids.*' => ['integer'],
            'extra_sets' => ['nullable', 'integer', 'min:0', 'max:200'],
            'price_per_set' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'items' => ['array'],
            'items.*.name' => ['nullable', 'string', 'max:60'],
            'items.*.sets' => ['nullable', 'integer', 'min:0', 'max:500'],
            'items.*.price' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'note' => ['nullable', 'string', 'max:255'],
            'tea' => ['nullable', 'boolean'],   // the form has the tea break list
            'tea_student_ids' => ['array'], 'tea_student_ids.*' => ['integer'],
            'tea_teacher_ids' => ['array'], 'tea_teacher_ids.*' => ['integer'],
            'tea_extra' => ['nullable', 'integer', 'min:0', 'max:200'],
            // Student id => price, for those who do not pay for it monthly.
            'lunch_prices' => ['array'], 'lunch_prices.*' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'tea_prices' => ['array'], 'tea_prices.*' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ], [], ['lunch_prices.*' => __('Price (RM)'), 'tea_prices.*' => __('Price (RM)')]);
        $date = Carbon::parse($data['date'])->startOfDay();
        $students = Student::whereIn('id', $data['student_ids'] ?? [])->pluck('id')->all();
        $teachers = User::teachers()->whereIn('id', $data['teacher_ids'] ?? [])->pluck('id')->all();
        $items = collect($data['items'] ?? [])->filter(fn ($l) => trim((string) ($l['name'] ?? '')) !== '' && (int) ($l['sets'] ?? 0) > 0)
            ->map(fn ($l) => ['name' => trim($l['name']), 'sets' => (int) $l['sets'], 'price' => round((float) ($l['price'] ?? 0), 2)])->values()->all();
        $tea = empty($data['tea']) ? null : [
            'students' => Student::whereIn('id', $data['tea_student_ids'] ?? [])->pluck('id')->all(),
            'teachers' => User::teachers()->whereIn('id', $data['tea_teacher_ids'] ?? [])->pluck('id')->all(),
            'extra' => (int) ($data['tea_extra'] ?? 0),
        ];
        $prices = ['lunch' => array_filter($data['lunch_prices'] ?? [], fn ($p) => $p !== null), 'tea_break' => array_filter($data['tea_prices'] ?? [], fn ($p) => $p !== null)];
        $before = LunchDay::recordsCharges() ? (LunchList::forDate($date)?->charges ?? []) : [];
        if (LunchDay::recordsCharges()) {
            $this->needPrices('lunch', 'lunch_prices', $students, $prices['lunch'], $before['lunch'] ?? []);
            $this->needPrices('tea_break', 'tea_prices', $tea['students'] ?? [], $prices['tea_break'], $before['tea_break'] ?? []);
        }
        $day = LunchList::save($date, $students, $teachers, (int) ($data['extra_sets'] ?? 0), (float) ($data['price_per_set'] ?? LunchDay::pricePerSet()), $data['note'] ?? null, $items, false, $tea, $prices);

        return redirect()->route('lunch.index', ['date' => $date->toDateString()] + (self::tab($request->input('tab')) === 'lunch' ? [] : ['tab' => self::tab($request->input('tab'))]))
            ->with('success', __('Lunch saved: :sets sets, RM:total.', ['sets' => $day->boughtSets(), 'total' => number_format($day->total, 2)]).$this->billed($before, $day->charges ?? []));
    }

    /** Anyone ticked who does not pay for it monthly needs a price (0 = free). */
    private function needPrices(string $service, string $field, array $ids, array $prices, array $saved): void
    {
        $missing = Student::whereIn('id', $ids)->orderBy('name')->get()
            ->reject(fn ($s) => $s->takes($service) || isset($prices[$s->id]) || isset($saved[$s->id]));
        if ($missing->isNotEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages([$field => __('Type the price for :names.', ['names' => $missing->pluck('name')->implode(', ')])]);
        }
    }

    /** " Added to the bill: Abu · Lunch RM6.00 (Dec 2026)." for prices that are new or changed. */
    private function billed(array $before, array $now): string
    {
        $new = [];
        foreach (['lunch' => __('Lunch'), 'tea_break' => __('Tea break')] as $kind => $label) {
            foreach ($now[$kind] ?? [] as $id => $c) {
                if ($c['price'] > 0 && $c != ($before[$kind][$id] ?? null)) {
                    $new[] = Student::find($id)?->name.' · '.$label.' RM'.number_format($c['price'], 2).' ('.Carbon::parse($c['month'].'-01')->format('M Y').')';
                }
            }
        }

        return $new ? ' '.__('Added to the bill: :list.', ['list' => implode(', ', $new)]) : '';
    }
}
