<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\StudentResult;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** School results: many per student, typed in by admins and teachers of the branch. */
class StudentResultTest extends TestCase
{
    use RefreshDatabase;

    private Student $ali;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-20 10:00');
        $this->ali = $this->student('Ali', Branch::orderBy('id')->value('id'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function student(string $name, int $branch): Student
    {
        $s = new Student(['name' => $name, 'is_active' => 1]);
        $s->branch_id = $branch;
        $s->save();

        return $s;
    }

    private function user(string $role): User
    {
        $u = new User(['name' => ucfirst($role), 'username' => $role.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $u->branch_id = $this->ali->branch_id;
        $u->save();

        return $u;
    }

    private function form(string $month, array $subjects, array $more = []): array
    {
        return $more + ['month' => $month, 'subjects' => array_map(fn ($s) => ['subject' => $s[0], 'mark' => $s[1], 'grade' => $s[2]], $subjects)];
    }

    private function teach(User $teacher, Student $student, array $more = []): void
    {
        OneToOneClass::create($more + ['student_id' => $student->id, 'teacher_id' => $teacher->id, 'subject' => 'Maths', 'day' => 2,
            'start_time' => '15:00', 'end_time' => '16:00', 'monthly_fee' => 100, 'commission_percent' => 30, 'start_date' => '2026-01-01', 'is_active' => true]);
    }

    public function test_teacher_reaches_only_the_students_they_teach(): void
    {
        $teacher = $this->user('teacher');
        $other = $this->user('teacher');
        $bala = $this->student('Bala', $this->ali->branch_id);
        $chong = $this->student('Chong', $this->ali->branch_id);
        $this->teach($teacher, $this->ali);
        $this->teach($other, $bala);
        $this->teach($teacher, $bala, ['end_date' => '2026-05-31']);   // not any more

        $this->actingAs($teacher);
        $this->get(route('student_result.index'))->assertOk()->assertSee('Ali')->assertDontSee('Bala')->assertDontSee('Chong');
        $menu = preg_quote(route('student_result.index'), '~');
        $this->assertSame(1, preg_match_all('~class="nav-link[^"]*" href="'.$menu.'"~', $this->get(route('my_leave.index'))->getContent()));   // once in the menu
        $this->get(route('my_classes.index'))->assertOk()->assertSee(route('student_result.show', $this->ali));
        foreach ([$bala, $chong] as $s) {
            $this->get(route('student_result.show', $s))->assertNotFound();
            $this->get(route('student_result.create', $s))->assertNotFound();
            $this->post(route('student_result.store', $s), $this->form('2026-06', [['BM', '60', '']]))->assertNotFound();
        }
        $theirs = StudentResult::create(['student_id' => $bala->id, 'month' => '2026-03-01', 'subjects' => [['subject' => 'BM', 'mark' => 50, 'grade' => null]], 'entered_by' => $teacher->id]);
        $this->get(route('student_result.edit', [$bala, $theirs->id]))->assertNotFound();
        $this->get(route('student_result.edit', [$this->ali, $theirs->id]))->assertNotFound();
        $this->put(route('student_result.update', [$bala, $theirs->id]), $this->form('2026-03', [['BM', '60', '']]))->assertNotFound();
        $this->delete(route('student_result.destroy', [$bala, $theirs->id]))->assertNotFound();
        $this->assertEquals(50, $theirs->fresh()->subjects[0]['mark']);

        // Every teacher has the daycare students too.
        $chong->update(['daycare' => 1]);
        $this->get(route('student_result.index'))->assertOk()->assertSee('Chong')->assertDontSee('Bala');
        $this->get(route('student_result.show', $chong))->assertOk();

        $this->actingAs($this->user('admin'));
        $this->get(route('student_result.index'))->assertSee('Ali')->assertSee('Bala')->assertSee('Chong');
    }

    public function test_march_stays_when_june_is_added(): void
    {
        $teacher = $this->user('teacher');
        $this->teach($teacher, $this->ali);
        $this->actingAs($teacher);
        $this->get(route('student_result.index'))->assertOk()->assertSee('Ali');
        $this->get(route('student_result.create', $this->ali))->assertOk()->assertSee('value="BM"', false);
        $this->post(route('student_result.store', $this->ali), $this->form('2026-03', [['BM', '65', 'C'], ['Maths', '80', ''], ['Science', '', '']], ['exam' => 'March test']))
            ->assertSessionHasNoErrors()->assertRedirect(route('student_result.show', $this->ali));
        $this->actingAs($this->user('admin'));
        $this->post(route('student_result.store', $this->ali), $this->form('2026-06', [['BM', '78.5', 'B'], ['Sejarah', '', 'A']]))->assertSessionHasNoErrors();

        $all = StudentResult::of($this->ali->id);
        $this->assertSame(['2026-03-01', '2026-06-01'], $all->map(fn ($r) => $r->month->toDateString())->all());
        $this->assertEquals(['BM' => [65, 'C'], 'Maths' => [80, null]], $all[0]->bySubject());   // the empty subject is left out
        $this->get(route('student_result.show', $this->ali))->assertOk()->assertSeeInOrder(['Mar 2026', 'March test', 'Jun 2026', 'BM', '65', '78.5', '▲13.5', 'Maths', 'Sejarah']);
        $this->get(route('student.show', $this->ali))->assertOk()->assertSee(route('student_result.create', $this->ali))->assertSee('78.5');

        // A teacher changes any result of their student but deletes only what they typed in.
        $this->actingAs($teacher);
        $this->get(route('student_result.edit', [$this->ali, $all[1]->id]))->assertOk()->assertDontSee('Delete this result');
        $this->delete(route('student_result.destroy', [$this->ali, $all[1]->id]))->assertForbidden();
        $this->get(route('student_result.edit', [$this->ali, $all[0]->id]))->assertOk()->assertSee('March test');
        $this->put(route('student_result.update', [$this->ali, $all[0]->id]), $this->form('2026-03', [['BM', '66', 'C']]))->assertSessionHasNoErrors();
        $this->assertEquals(['BM' => [66, 'C']], $all[0]->fresh()->bySubject());
        $this->assertSame($teacher->id, $all[0]->fresh()->entered_by);
        $this->actingAs($this->user('admin'));
        $this->delete(route('student_result.destroy', [$this->ali, $all[0]->id]))->assertRedirect();
        $this->assertSame(1, StudentResult::count());
    }

    public function test_wrong_input_is_refused(): void
    {
        $this->actingAs($this->user('admin'));
        $post = fn (array $data) => $this->post(route('student_result.store', $this->ali), $data);
        $post($this->form('2026-07', [['BM', '60', '']]))->assertSessionHasErrors('month');   // not yet
        $post($this->form('2026-06', [['BM', '101', '']]))->assertSessionHasErrors('subjects.0.mark');
        $post($this->form('2026-06', [['BM', '', '']]))->assertSessionHasErrors('subjects');
        $post($this->form('2026-06', [['', '60', '']]))->assertSessionHasErrors('subjects');
        $post($this->form('2026-06', [['BM', '60', ''], ['bm', '70', '']]))->assertSessionHasErrors('subjects');
        $this->assertSame(0, StudentResult::count());
    }

    public function test_other_branch_and_parents_are_kept_out(): void
    {
        $other = Branch::create(['name' => 'Other', 'is_active' => 1]);
        $bala = $this->student('Bala', $other->id);
        foreach (['teacher', 'admin'] as $role) {
            $this->actingAs($this->user($role));
            $this->get(route('student_result.index'))->assertOk()->assertDontSee('Bala');
            $this->get(route('student_result.show', $bala))->assertNotFound();
            $this->post(route('student_result.store', $bala), $this->form('2026-06', [['BM', '60', '']]))->assertNotFound();
        }
        $this->actingAs($this->user('parent'));
        $status = $this->get(route('student_result.show', $this->ali))->status();
        $this->assertContains($status, [302, 403, 404]);
        $this->post(route('student_result.store', $this->ali), $this->form('2026-06', [['BM', '60', '']]));
        $this->assertSame(0, StudentResult::count());
    }
}
