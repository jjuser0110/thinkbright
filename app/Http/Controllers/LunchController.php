<?php

namespace App\Http\Controllers;

use App\Models\LunchDay;
use App\Models\Student;
use App\Models\User;
use App\Support\LunchList;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Admin: the day's lunch list (students paid through Bath & Lunch, teachers free) and its cost. */
class LunchController extends Controller
{
    public function index(Request $request)
    {
        LunchList::autoFill();
        $date = Carbon::parse($request->query('date') ?: today())->startOfDay();
        $day = LunchList::forDate($date);
        $suggested = LunchList::suggested($date);

        return view('lunch.index', [
            'date' => $date,
            'day' => $day,
            'students' => Student::active()->orderBy('name')->get(['id', 'name', 'bath_lunch']),
            'teachers' => User::teachers()->where('is_active', 1)->orderBy('name')->get(['id', 'name']),
            'pickedStudents' => $day ? collect($day->student_ids) : $suggested['students']->pluck('id'),
            'pickedTeachers' => $day ? collect($day->teacher_ids) : $suggested['teachers']->pluck('id'),
            'price' => $day?->price_per_set ?? LunchDay::pricePerSet(),
            'mealPrice' => \App\Models\Setting::lunchMealPrice(),
            'recent' => LunchDay::orderByDesc('date')->take(10)->get(),
            // Lines to show: this day's, else last time's items (sets left empty), else one empty line.
            'lines' => $day ? $day->lines() : $this->lastItems(),
            'itemNames' => LunchDay::whereNotNull('items')->orderByDesc('date')->take(60)->get()->flatMap(fn ($d) => array_column($d->items, 'name'))->unique()->values(),
            'bankAccounts' => \App\Models\BankAccount::with('bank')->orderBy('account_name')->get(),
            'paidFrom' => $this->paidFrom($day),
            // The usual list for this date (to tag each name Regular / Added / Cancelled), and Mon-Fri of its week.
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
            $out[] = ['date' => $d, 'count' => $people['count'], 'students' => $eating->count(),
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

            return [$date->toDateString() => ['date' => $date] + LunchList::people($date)];
        });
        $only = $request->query('day');

        return view('lunch.week', [
            'weekStart' => $monday,
            'days' => $days,
            'only' => $only && $days->has($only) ? $only : null,
        ]);
    }

    private function lastItems(): array
    {
        $last = LunchDay::whereNotNull('items')->orderByDesc('date')->first();

        return $last ? array_map(fn ($l) => ['name' => $l['name'], 'sets' => null, 'price' => $l['price']], $last->items) : [['name' => '', 'sets' => null, 'price' => null]];
    }

    /** Bank account of this day's lunch expense, else the one used last time ('' = cash). */
    private function paidFrom(?LunchDay $day): string
    {
        $expense = $day ? \App\Models\Payment::where('source_type', $day->getMorphClass())->where('source_id', $day->id)->first() : null;
        if ($expense) {
            return (string) (\App\Support\BankLedger::for($expense)?->bank_account_id ?? '');
        }
        $lunchExpenses = \App\Models\Payment::where('source_type', (new LunchDay)->getMorphClass())->pluck('id');

        return (string) (\App\Models\Transaction::where('source_type', (new \App\Models\Payment)->getMorphClass())
            ->whereIn('source_id', $lunchExpenses)->latest('id')->value('bank_account_id') ?? '');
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
            'bank_account_id' => ['nullable', 'integer'],
        ]);
        $date = Carbon::parse($data['date'])->startOfDay();
        $students = Student::whereIn('id', $data['student_ids'] ?? [])->pluck('id')->all();
        $teachers = User::teachers()->whereIn('id', $data['teacher_ids'] ?? [])->pluck('id')->all();
        $items = collect($data['items'] ?? [])->filter(fn ($l) => trim((string) ($l['name'] ?? '')) !== '' && (int) ($l['sets'] ?? 0) > 0)
            ->map(fn ($l) => ['name' => trim($l['name']), 'sets' => (int) $l['sets'], 'price' => round((float) ($l['price'] ?? 0), 2)])->values()->all();
        $day = LunchList::save($date, $students, $teachers, (int) ($data['extra_sets'] ?? 0), (float) ($data['price_per_set'] ?? LunchDay::pricePerSet()), $data['note'] ?? null, $items);

        // Paid from a bank account: one debit linked to the day's lunch expense (cash: none).
        $expense = \App\Models\Payment::where('source_type', $day->getMorphClass())->where('source_id', $day->id)->first();
        $account = ($data['bank_account_id'] ?? null) ? \App\Models\BankAccount::find($data['bank_account_id']) : null;
        if ($expense && $account && $day->total > 0) {
            \App\Support\BankLedger::debit($expense, $account->id, (float) $day->total, $date->toDateString(), $expense->title);
        } elseif ($expense) {
            \App\Support\BankLedger::remove($expense);
        }

        return redirect()->route('lunch.index', ['date' => $date->toDateString()])
            ->with('success', __('Lunch saved: :sets sets, RM:total.', ['sets' => $day->boughtSets(), 'total' => number_format($day->total, 2)]));
    }
}
