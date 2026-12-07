<?php

namespace App\Http\Controllers;

use App\Models\MakeupLesson;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin: missed 1-to-1 lessons and their make-up or cover teacher. */
class MakeupLessonController extends Controller
{
    public function index(Request $request)
    {
        MakeupLesson::sync();

        $status = $request->query('status', 'waiting');
        $status = array_key_exists($status, MakeupLesson::STATUSES) || $status === 'all' ? $status : 'waiting';

        return view('makeup.index', [
            'lessons' => MakeupLesson::with(['oneToOneClass.teacher', 'student', 'teacher'])
                ->when($status !== 'all', fn ($q) => $q->where('status', $status))
                ->orderBy($status === 'waiting' ? 'missed_date' : 'updated_at', $status === 'waiting' ? 'asc' : 'desc')
                ->paginate(50)->withQueryString(),
            'counts' => MakeupLesson::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'status' => $status,
        ]);
    }

    public function edit(MakeupLesson $makeup)
    {
        return view('makeup.edit', [
            'lesson' => $makeup->load(['oneToOneClass.teacher', 'student']),
            'teachers' => User::whereIn('role', ['teacher', 'admin'])->where('is_active', 1)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, MakeupLesson $makeup)
    {
        $data = $request->validate([
            'plan' => ['required', Rule::in(array_keys(MakeupLesson::PLANS))],
            'makeup_date' => ['nullable', 'required_if:plan,makeup', 'date'],
            'start_time' => ['nullable', 'required_if:plan,makeup', 'date_format:H:i'],
            'end_time' => ['nullable', 'required_if:plan,makeup', 'date_format:H:i', 'after:start_time'],
            'teacher_id' => ['nullable', 'required_unless:plan,none', Rule::exists('users', 'id')],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $class = $makeup->oneToOneClass;
        if ($data['plan'] === 'none') {
            $data = array_merge($data, ['makeup_date' => null, 'start_time' => null, 'end_time' => null, 'teacher_id' => null, 'status' => 'skipped']);
        } elseif ($data['plan'] === 'cover') {
            // Same day and time as the missed lesson, only the teacher changes.
            $data = array_merge($data, ['makeup_date' => $makeup->missed_date->toDateString(),
                'start_time' => substr($class->start_time, 0, 5), 'end_time' => substr($class->end_time, 0, 5), 'status' => 'scheduled']);
        } else {
            $data['status'] = 'scheduled';
        }

        $makeup->update($data);

        return redirect()->route('makeup.index', ['status' => $makeup->status])->with('success', __('Make-up saved.'));
    }

    /** Mark a scheduled make-up as taught, or back to scheduled. */
    public function done(MakeupLesson $makeup)
    {
        abort_unless(in_array($makeup->status, ['scheduled', 'done'], true), 422);
        $makeup->update(['status' => $makeup->status === 'done' ? 'scheduled' : 'done']);

        return back()->with('success', __('Make-up saved.'));
    }
}
