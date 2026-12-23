<?php

namespace App\Http\Controllers;

use App\Models\StudentComment;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Teacher: write this month's comment for each of their 1-to-1 students. */
class StudentCommentController extends Controller
{
    public function index(Request $request)
    {
        [$year, $month] = $this->month($request);
        $user = $request->user();

        $students = self::studentsOf($user, $year, $month)->groupBy(fn ($r) => $r[0]->id)
            ->map(fn ($rows) => (object) ['student' => $rows->first()[0], 'subjects' => $rows->pluck(1)->unique()->implode(', ')])
            ->sortBy(fn ($s) => $s->student->name)->values();

        return view('student_comment.index', [
            'students' => $students,
            'comments' => StudentComment::allBranches()->where('teacher_id', $user->id)->where('year', $year)->where('month', $month)
                ->pluck('comment', 'student_id'),
            'notes' => \App\Models\StudentNote::allBranches()->where('teacher_id', $user->id)
                ->whereYear('created_at', $year)->whereMonth('created_at', $month)->latest()->get()->groupBy('student_id'),
            'year' => $year,
            'month' => $month,
        ]);
    }

    public function store(Request $request)
    {
        [$year, $month] = $this->month($request);
        $user = $request->user();
        $data = $request->validate(['comment' => ['array'], 'comment.*' => ['nullable', 'string', 'max:2000']]);
        $allowed = self::studentsOf($user, $year, $month)->map(fn ($r) => (int) $r[0]->id)->unique()->values()->all();

        foreach ($data['comment'] ?? [] as $studentId => $text) {
            if (! in_array((int) $studentId, $allowed, true)) continue;
            $keys = ['student_id' => (int) $studentId, 'teacher_id' => $user->id, 'year' => $year, 'month' => $month];
            if (trim((string) $text) === '') {
                StudentComment::allBranches()->where($keys)->delete();
                continue;
            }
            StudentComment::allBranches()->updateOrCreate($keys, ['comment' => trim($text)]);
        }

        return redirect()->route('student_comment.index', ['month' => sprintf('%04d-%02d', $year, $month)])->with('success', __('Comments saved.'));
    }

    /** Add a short note on one of my students, any time. */
    /**
     * The teacher's students in the month, each as [Student, subject]: their 1-to-1 students and the students
     * in their secondary classes.
     *
     * @return \Illuminate\Support\Collection<int, array{0: \App\Models\Student, 1: string}>
     */
    private static function studentsOf($user, int $year, int $month): \Illuminate\Support\Collection
    {
        $rows = $user->oneToOneClasses()->with('student')->activeInMonth($year, $month)->get()
            ->filter(fn ($c) => $c->student)->map(fn ($c) => [$c->student, $c->subject]);
        if (\App\Models\SecondaryClass::ready()) {
            $classes = \App\Models\SecondaryClass::allBranches()->where('teacher_id', $user->id)->where('is_active', true)->pluck('subject', 'id');
            \App\Models\SecondaryEnrolment::allBranches()->with('student')->whereIn('secondary_class_id', $classes->keys())->inMonth($year, $month)->get()
                ->filter(fn ($e) => $e->student)->each(function ($e) use ($rows, $classes) {
                    $rows->push([$e->student, $classes[$e->secondary_class_id]]);
                });
        }

        return $rows->values();
    }

    public function storeNote(Request $request)
    {
        $user = $request->user();
        $data = $request->validate(['student_id' => ['required', 'integer'], 'note' => ['required', 'string', 'max:500']]);
        $mine = self::studentsOf($user, (int) now()->year, (int) now()->month)->contains(fn ($r) => $r[0]->id === (int) $data['student_id']);
        abort_unless($mine, 403);

        \App\Models\StudentNote::create(['student_id' => (int) $data['student_id'], 'teacher_id' => $user->id, 'note' => trim($data['note'])]);

        return back()->with('success', __('Note added.'));
    }

    public function destroyNote(Request $request, int $note)
    {
        $note = \App\Models\StudentNote::allBranches()->where('teacher_id', $request->user()->id)->findOrFail($note);
        $note->delete();

        return back()->with('success', __('Note deleted.'));
    }

    /** ?month=YYYY-MM, this month by default; no later than this month. */
    private function month(Request $request): array
    {
        $value = (string) $request->input('month');
        $date = preg_match('/^\d{4}-\d{2}$/', $value) ? Carbon::createFromFormat('Y-m-d', $value.'-01') : now();
        if ($date->gt(now())) $date = now();

        return [$date->year, $date->month];
    }
}
