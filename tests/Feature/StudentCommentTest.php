<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\StudentComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentCommentTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $teacher;
    private User $otherTeacher;
    private Student $ali;
    private Student $bala;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::orderBy('id')->first();
        $this->teacher = $this->user('teacher');
        $this->otherTeacher = $this->user('teacher');
        $this->ali = $this->student('Ali');
        $this->bala = $this->student('Bala');
        $this->classFor($this->ali, $this->teacher);
        $this->classFor($this->bala, $this->otherTeacher);
    }

    private function user(string $role): User
    {
        $user = new User(['name' => ucfirst($role).' '.uniqid(), 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $user->branch_id = $this->branch->id;
        $user->save();

        return $user;
    }

    private function student(string $name): Student
    {
        $student = new Student(['name' => $name, 'is_active' => 1]);
        $student->branch_id = $this->branch->id;
        $student->save();

        return $student;
    }

    private function classFor(Student $student, User $teacher): void
    {
        OneToOneClass::create(['student_id' => $student->id, 'teacher_id' => $teacher->id, 'subject' => 'Maths', 'day' => 2,
            'start_time' => '15:00', 'end_time' => '16:00', 'monthly_fee' => 100, 'commission_percent' => 30,
            'start_date' => now()->subMonths(2)->toDateString(), 'is_active' => true]);
    }

    public function test_teacher_writes_comments_for_own_students_only(): void
    {
        $this->actingAs($this->teacher)->get(route('student_comment.index'))->assertOk()->assertSee('Ali')->assertDontSee('Bala');

        $this->actingAs($this->teacher)->post(route('student_comment.store'), [
            'comment' => [$this->ali->id => 'Good progress in fractions.', $this->bala->id => 'Not my student'],
        ])->assertRedirect();

        $this->assertSame(1, StudentComment::count());
        $comment = StudentComment::first();
        $this->assertSame($this->ali->id, $comment->student_id);
        $this->assertSame(now()->month, $comment->month);
        $this->assertSame($this->branch->id, $comment->branch_id);

        // Saving again updates it; an empty box removes it.
        $this->actingAs($this->teacher)->post(route('student_comment.store'), ['comment' => [$this->ali->id => 'Better now.']]);
        $this->assertSame('Better now.', StudentComment::first()->comment);
        $this->actingAs($this->teacher)->post(route('student_comment.store'), ['comment' => [$this->ali->id => '']]);
        $this->assertSame(0, StudentComment::count());
    }

    public function test_shows_last_12_months_and_older_on_request(): void
    {
        foreach ([0 => 'Newest note', 11 => 'Eleven months ago', 13 => 'Over a year ago'] as $back => $text) {
            $d = now()->subMonths($back);
            StudentComment::create(['student_id' => $this->ali->id, 'teacher_id' => $this->teacher->id, 'year' => $d->year, 'month' => $d->month, 'comment' => $text]);
        }
        $admin = $this->user('admin');

        $this->actingAs($admin)->get(route('student.show', $this->ali))
            ->assertSee('Newest note')->assertSee('Eleven months ago')->assertDontSee('Over a year ago')->assertSee('Show older comments');
        $this->actingAs($admin)->get(route('student.show', [$this->ali, 'older_comments' => 1]))
            ->assertSee('Over a year ago')->assertDontSee('Show older comments');
    }

    public function test_teacher_adds_notes_any_time_and_parent_sees_them(): void
    {
        $this->actingAs($this->teacher)->post(route('student_comment.note'), ['student_id' => $this->ali->id, 'note' => 'Big improvement in the test.'])->assertRedirect();
        $this->actingAs($this->teacher)->post(route('student_comment.note'), ['student_id' => $this->ali->id, 'note' => 'Forgot homework today.']);
        $this->actingAs($this->teacher)->post(route('student_comment.note'), ['student_id' => $this->bala->id, 'note' => 'x'])->assertForbidden();
        $this->assertSame(2, \App\Models\StudentNote::count());

        $this->actingAs($this->teacher)->get(route('student_comment.index'))->assertSee('Big improvement in the test.');

        $parent = $this->user('parent');
        $parent->children()->attach($this->ali->id);
        $this->actingAs($parent)->get(route('parent.home'))->assertSee('Big improvement in the test.')->assertSee('Forgot homework today.');

        // A parent with a login is told about new notes.
        $this->actingAs($this->teacher)->post(route('student_comment.note'), ['student_id' => $this->ali->id, 'note' => 'Well done.']);
        $this->assertSame('Ali: new note from '.$this->teacher->name, $parent->notifications()->first()->data['message']);

        // Only the teacher who wrote a note can delete it.
        $note = \App\Models\StudentNote::first();
        $this->actingAs($this->otherTeacher)->delete(route('student_comment.note_destroy', $note->id))->assertNotFound();
        $this->actingAs($this->teacher)->delete(route('student_comment.note_destroy', $note->id))->assertRedirect();
        $this->assertSame(2, \App\Models\StudentNote::count());
    }

    public function test_parent_and_admin_see_the_comment(): void
    {
        $this->actingAs($this->teacher)->post(route('student_comment.store'), ['comment' => [$this->ali->id => 'Good progress in fractions.']]);

        $admin = $this->user('admin');
        $this->actingAs($admin)->get(route('student.show', $this->ali))->assertOk()->assertSee('Good progress in fractions.');

        $parent = $this->user('parent');
        $parent->children()->attach($this->ali->id);
        $this->actingAs($parent)->get(route('parent.home'))->assertOk()->assertSee('Good progress in fractions.')->assertSee($this->teacher->name);
    }
}
