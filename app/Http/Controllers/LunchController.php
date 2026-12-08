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
            'recent' => LunchDay::orderByDesc('date')->take(10)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'student_ids' => ['array'], 'student_ids.*' => ['integer'],
            'teacher_ids' => ['array'], 'teacher_ids.*' => ['integer'],
            'extra_sets' => ['nullable', 'integer', 'min:0', 'max:200'],
            'price_per_set' => ['required', 'numeric', 'min:0', 'max:1000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $date = Carbon::parse($data['date'])->startOfDay();
        $students = Student::whereIn('id', $data['student_ids'] ?? [])->pluck('id')->all();
        $teachers = User::teachers()->whereIn('id', $data['teacher_ids'] ?? [])->pluck('id')->all();
        $day = LunchList::save($date, $students, $teachers, (int) ($data['extra_sets'] ?? 0), (float) $data['price_per_set'], $data['note'] ?? null);

        return redirect()->route('lunch.index', ['date' => $date->toDateString()])
            ->with('success', __('Lunch saved: :sets sets, RM:total.', ['sets' => $day->sets(), 'total' => number_format($day->total, 2)]));
    }
}
