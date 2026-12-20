<?php

namespace App\Http\Controllers;

use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\StudentResult;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** School results, typed in and looked back on by admins and teachers (see StudentResult::studentsFor). Parents do not see them. */
class StudentResultController extends Controller
{
    /** Subjects waiting in the form of a student's first result. */
    private const USUAL = ['BM', 'BI', 'BC', 'Maths', 'Science'];

    public function index(Request $request)
    {
        $this->ready();
        $students = StudentResult::studentsFor($request->user())->active()->with('school')->orderBy('name')->get();

        return view('student_result.index', [
            'students' => $students,
            'results' => StudentResult::whereIn('student_id', $students->pluck('id'))->orderBy('month')->orderBy('id')->get()->groupBy('student_id'),
        ]);
    }

    public function show(Request $request, Student $student)
    {
        $this->ready($request, $student);

        return view('student_result.show', ['student' => $student, 'results' => StudentResult::of($student->id)]);
    }

    public function create(Request $request, Student $student)
    {
        $this->ready($request, $student);
        $last = StudentResult::of($student->id)->last();

        return view('student_result.form', [
            'student' => $student,
            'result' => null,
            // The subjects of last time, to be filled in.
            'rows' => array_map(fn ($s) => ['subject' => $s], $last ? array_column($last->subjects, 'subject') : self::USUAL),
            'subjects' => OneToOneClass::SUBJECTS,
        ]);
    }

    public function edit(Request $request, Student $student, int $result)
    {
        $result = $this->result($request, $student, $result);

        return view('student_result.form', ['student' => $student, 'result' => $result, 'rows' => $result->subjects, 'subjects' => OneToOneClass::SUBJECTS]);
    }

    public function store(Request $request, Student $student)
    {
        $this->ready($request, $student);
        StudentResult::create($this->validated($request) + ['student_id' => $student->id, 'entered_by' => $request->user()->id]);

        return redirect()->route('student_result.show', $student)->with('success', __('Result saved.'));
    }

    public function update(Request $request, Student $student, int $result)
    {
        $this->result($request, $student, $result)->update($this->validated($request));

        return redirect()->route('student_result.show', $student)->with('success', __('Result saved.'));
    }

    public function destroy(Request $request, Student $student, int $result)
    {
        $result = $this->result($request, $student, $result);
        abort_unless($result->canDelete($request->user()), 403);
        $result->delete();

        return redirect()->route('student_result.show', $student)->with('success', __('Result deleted.'));
    }

    /** The table is there, and the user may see this student. */
    private function ready(?Request $request = null, ?Student $student = null): void
    {
        abort_unless(StudentResult::ready(), 404);
        abort_if($student && ! StudentResult::studentsFor($request->user())->whereKey($student->id)->exists(), 404);
    }

    /** This student's result. */
    private function result(Request $request, Student $student, int $id): StudentResult
    {
        $this->ready($request, $student);

        return StudentResult::where('student_id', $student->id)->findOrFail($id);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')],
            'exam' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
            'subjects' => ['array', 'max:30'],
            'subjects.*.subject' => ['nullable', 'string', 'max:60'],
            'subjects.*.mark' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'subjects.*.grade' => ['nullable', 'string', 'max:5'],
        ], ['subjects.*.mark.max' => __('A mark is from 0 to 100.')]);

        // A line without mark and grade is left out.
        $rows = collect($data['subjects'] ?? [])->map(fn ($r) => [
            'subject' => trim((string) ($r['subject'] ?? '')),
            'mark' => isset($r['mark']) ? round((float) $r['mark'], 1) : null,
            'grade' => trim((string) ($r['grade'] ?? '')) ?: null,
        ])->filter(fn ($r) => $r['mark'] !== null || $r['grade'] !== null)->values();

        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['subjects' => __('Type at least one mark or grade.')]);
        }
        if ($rows->contains(fn ($r) => $r['subject'] === '')) {
            throw ValidationException::withMessages(['subjects' => __('Type the subject of every mark.')]);
        }
        if ($rows->map(fn ($r) => mb_strtolower($r['subject']))->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['subjects' => __('The same subject is there twice.')]);
        }

        return ['month' => Carbon::createFromFormat('!Y-m', $data['month'])->toDateString(), 'exam' => $data['exam'] ?? null, 'note' => $data['note'] ?? null, 'subjects' => $rows->all()];
    }
}
