<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\ClassAttendance;
use App\Models\OneToOneClass;
use App\Models\SecondaryClass;
use App\Models\SecondaryEnrolment;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Secondary classes: group classes with seats (Form 1-3: 8, Form 4-6: 6), own bill amount, attendance for the whole class. */
class SecondaryClassTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private User $admin;

    private User $amy;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-03 09:00'); // a Wednesday
        $this->branch = Branch::orderBy('id')->value('id');
        $this->admin = $this->user('admin', 'Admin');
        $this->amy = $this->user('teacher', 'Amy');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, string $name, ?int $branch = null): User
    {
        $u = new User(['name' => $name, 'username' => $name.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $u->branch_id = $branch ?? $this->branch;
        $u->save();

        return $u;
    }

    private function student(string $name, ?int $branch = null): Student
    {
        $s = new Student(['name' => $name, 'is_active' => 1]);
        $s->branch_id = $branch ?? $this->branch;
        $s->save();

        return $s;
    }

    private function form(array $more = []): array
    {
        return $more + ['level' => 'form1', 'subject' => 'Maths', 'teacher_id' => $this->amy->id, 'day' => 3, 'start_time' => '16:00',
            'capacity' => 8, 'monthly_fee' => 160, 'commission_percent' => 50, 'start_date' => '2027-01-01'];
    }

    private function makeClass(array $more = []): SecondaryClass
    {
        $this->actingAs($this->admin)->post('/secondary', $this->form($more))->assertRedirect();

        return SecondaryClass::latest('id')->first();
    }

    public function test_admin_adds_a_class_of_two_hours_and_sees_it_listed_with_seats(): void
    {
        $class = $this->makeClass();
        $this->assertSame('18:00', substr($class->end_time, 0, 5));
        $this->assertSame($this->branch, $class->branch_id);

        $this->get('/secondary')->assertOk()->assertSee('Maths')->assertSee('0/8')->assertSee(__('Teachers: secondary classes a week'))->assertSee('Amy');
        $this->get('/secondary/timetable')->assertOk()->assertSee(__('Teachers: secondary classes a week'));
        $this->get('/secondary/'.$class->id)->assertOk()->assertSee(__('Add a student'));
        $this->get('/secondary/'.$class->id.'/edit')->assertOk();
        $this->get('/secondary/create')->assertOk();
    }

    public function test_a_full_class_takes_nobody_else_and_shows_full(): void
    {
        $class = $this->makeClass(['level' => 'form4', 'capacity' => 2]);
        foreach (['Ali', 'Bob'] as $n) {
            $this->post("/secondary/{$class->id}/students", ['student_id' => $this->student($n)->id, 'start_date' => '2027-03-03'])->assertSessionHasNoErrors();
        }
        $cara = $this->student('Cara');
        $this->post("/secondary/{$class->id}/students", ['student_id' => $cara->id, 'start_date' => '2027-03-03'])->assertSessionHasErrors('student_id');
        $this->assertSame(2, $class->taken());
        $this->get('/secondary')->assertSee('2/2')->assertSee(__('Full'));
        $this->get('/secondary/timetable')->assertOk()->assertSee(__('Full'));

        // On the student form the full class cannot be ticked, and posting it anyway is refused.
        $this->get('/student/edit/'.$cara->id)->assertOk()->assertSee('data-sec-pick="'.$class->id.'"', false)->assertSee(__('Full'));
        $this->post('/student/update/'.$cara->id, ['name' => 'Cara', 'is_active' => 1, 'secondary_join' => [$class->id]]);
        $this->assertSame(0, SecondaryEnrolment::where('student_id', $cara->id)->count());

        // One leaves: a seat opens.
        $e = SecondaryEnrolment::where('secondary_class_id', $class->id)->first();
        $this->post("/secondary/{$class->id}/students/{$e->id}/leave")->assertRedirect();
        $this->assertFalse($class->fresh()->isFull());
    }

    public function test_new_class_form_takes_its_first_students_up_to_the_seats(): void
    {
        $a = $this->student('Ali');
        $b = $this->student('Bob');
        $c = $this->student('Cara');
        $this->actingAs($this->admin)->get('/secondary/create')->assertOk()->assertSee('Ali')->assertSee(__('Fee & commission'));
        $this->post('/secondary', $this->form(['capacity' => 2, 'student_ids' => [$a->id, $b->id, $c->id]]))->assertSessionHasErrors('student_ids');
        $this->assertSame(0, SecondaryClass::count());
        $this->post('/secondary', $this->form(['capacity' => 2, 'student_ids' => [$a->id, $b->id]]))->assertRedirect();
        $this->assertSame(2, SecondaryClass::first()->taken());

        // The teacher's secondary class shows busy on the shared calendar (1-to-1 forms too).
        $busy = $this->getJson('/one-to-one/busy?teacher_id='.$this->amy->id)->assertOk()->json();
        $this->assertContains('16:00', array_column($busy, 'start'));
    }

    public function test_seats_cannot_go_below_students_in_the_class(): void
    {
        $class = $this->makeClass(['capacity' => 2]);
        foreach (['Ali', 'Bob'] as $n) {
            $this->post("/secondary/{$class->id}/students", ['student_id' => $this->student($n)->id, 'start_date' => '2027-03-03']);
        }
        $this->put('/secondary/'.$class->id, $this->form(['capacity' => 1, 'is_active' => 1]))->assertSessionHasErrors('capacity');
    }

    public function test_many_classes_can_run_at_once_and_a_clash_for_the_same_student_or_teacher_is_a_warning(): void
    {
        $bob = $this->user('teacher', 'Bob');
        $maths = $this->makeClass();
        $science = $this->makeClass(['subject' => 'Science', 'teacher_id' => $bob->id, 'start_time' => '17:00']);
        $this->assertNotNull($science->id);

        // Same teacher at an overlapping time: a warning that lists the clash; saved after "I know, save anyway".
        $this->post('/secondary', $this->form(['subject' => 'BM', 'start_time' => '17:00']))->assertSessionHasErrors('clash', null, 'clash');
        $this->assertStringContainsString('Amy: Secondary Maths', session('errors')->getBag('clash')->first('clash'));
        $this->post('/secondary', $this->form(['subject' => 'BM', 'start_time' => '17:00', 'confirm_clash' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(3, SecondaryClass::count());

        // A student in Maths taking Science at 17:00 (or a 1-to-1 lesson then): a warning first.
        $ali = $this->student('Ali');
        SecondaryClassControllerJoin::run($ali, $maths);
        $join = ['student_id' => $ali->id, 'start_date' => '2027-03-03'];
        $this->post("/secondary/{$science->id}/students", $join)->assertSessionHasErrors('clash', null, 'clash');
        $this->assertSame(0, $science->taken());
        $this->get("/secondary/{$science->id}")->assertOk()->assertSee('I know, save anyway');
        $this->post("/secondary/{$science->id}/students", $join + ['confirm_clash' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, $science->taken());
        $joe = $this->student('Joe');
        OneToOneClass::create(['student_id' => $joe->id, 'teacher_id' => $bob->id, 'subject' => 'BI', 'day' => 3, 'start_time' => '16:30', 'end_time' => '18:00',
            'monthly_fee' => 100, 'commission_percent' => 30, 'start_date' => '2027-01-01', 'is_active' => true]);
        $this->post("/secondary/{$maths->id}/students", ['student_id' => $joe->id, 'start_date' => '2027-03-03'])->assertSessionHasErrors('clash', null, 'clash');
        $this->assertStringContainsString('Joe: 1-to-1 BI', session('errors')->getBag('clash')->first('clash'));

        // A full class stays a hard stop, even with "save anyway".
        $small = $this->makeClass(['subject' => 'Chem', 'teacher_id' => $bob->id, 'day' => 5, 'capacity' => 1]);
        SecondaryClassControllerJoin::run($ali, $small);
        $this->post("/secondary/{$small->id}/students", ['student_id' => $joe->id, 'start_date' => '2027-03-03', 'confirm_clash' => 1])->assertSessionHasErrors('student_id');
    }

    public function test_teacher_dashboard_coming_up_lists_secondary_lessons_with_a_tag(): void
    {
        $tomorrow = today()->addDay();
        $this->makeClass(['subject' => 'Sejarah', 'day' => $tomorrow->dayOfWeekIso, 'start_time' => '10:00', 'start_date' => today()->toDateString()]);
        $this->actingAs($this->amy)->get('/dashboard')->assertOk()
            ->assertSee(__('Upcoming classes'))
            ->assertSee('tb-class-tag tb-svc-secondary', false)
            ->assertSeeInOrder([$tomorrow->format('d M'), 'Sejarah · Form 1']);
    }

    public function test_dashboard_attendance_card_lists_today_and_past_lessons_not_marked(): void
    {
        // Today is Wednesday 03 Mar. Maths: every Wednesday (today and 24 Feb). Science: every Monday (01 Mar).
        $maths = $this->makeClass();
        $this->makeClass(['subject' => 'Science', 'day' => 1, 'start_time' => '10:00']);
        $ali = $this->student('Ali');
        SecondaryClassControllerJoin::run($ali, $maths);
        $mark = fn ($date) => \App\Models\ClassAttendance::create(['attendable_type' => SecondaryClass::class, 'attendable_id' => $maths->id,
            'date' => $date, 'student_id' => $ali->id, 'status' => 'present', 'marked_by' => $this->amy->id]);

        $mark('2027-02-24');
        $page = $this->actingAs($this->amy)->get('/dashboard')->assertOk()->assertSee(__('Attendance to mark'));
        $page->assertDontSee('24 Feb')->assertSee('01 Mar');       // marked past lesson hidden, unmarked past lesson shown
        $this->assertStringContainsString('Maths · Form 1', $page->getContent()); // today's lesson

        // Today's lesson stays after it is marked (to fix a mistake).
        $mark('2027-03-03');
        $this->get('/dashboard')->assertSee('Maths · Form 1')->assertDontSee(__('All done'));
    }

    public function test_admin_dashboard_counts_secondary_students_lists_lessons_and_flags_unmarked(): void
    {
        // Today is Wednesday 03 Mar: Maths runs today; it also ran on 24 Feb (not marked).
        $maths = $this->makeClass();
        SecondaryClassControllerJoin::run($this->student('Ali'), $maths);
        SecondaryClassControllerJoin::run($this->student('Siti'), $maths);
        $page = $this->actingAs($this->admin)->get('/dashboard')->assertOk();
        $page->assertSee(__('Secondary students'))->assertDontSee(__('1-to-1 teachers'))
            ->assertSee(__('Upcoming classes'))->assertSee('tb-class-tag tb-svc-secondary', false)
            ->assertSee(__(':n lesson(s) not marked by teachers (last 7 days)', ['n' => 1]));

        // Amy asks for leave on Wednesday 10 Mar: the secondary lesson is counted.
        \App\Models\LeaveApplication::create(['user_id' => $this->amy->id, 'type' => 'annual', 'start_date' => '2027-03-10', 'end_date' => '2027-03-10', 'days' => 1, 'status' => 'pending']);
        $this->get('/dashboard')->assertSee(__(':n secondary lesson(s) affected', ['n' => 1]));
    }

    public function test_one_to_one_and_make_up_times_also_check_secondary_classes(): void
    {
        $maths = $this->makeClass();   // Wednesday 16:00 - 18:00, teacher Amy
        $ali = $this->student('Ali');
        SecondaryClassControllerJoin::run($ali, $maths);
        $siti = $this->student('Siti');
        $lesson = ['teacher_id' => $this->amy->id, 'subject' => 'BI', 'days' => [3], 'start_time' => '17:00', 'end_time' => '18:30',
            'monthly_fee' => 200, 'commission_percent' => 30, 'start_date' => '2027-01-01', 'is_active' => 1];

        // Amy teaches the secondary class then.
        $this->post(route('one_to_one.store'), $lesson + ['student_id' => $siti->id])->assertSessionHasErrors('clash', null, 'clash');
        $this->assertStringContainsString('Amy: Secondary Maths', session('errors')->getBag('clash')->first('clash'));
        // Ali is in the secondary class then (another teacher).
        $bob = $this->user('teacher', 'Bob');
        $this->post(route('one_to_one.store'), ['teacher_id' => $bob->id, 'student_id' => $ali->id] + $lesson)->assertSessionHasErrors('clash', null, 'clash');
        $this->assertStringContainsString('Ali: Secondary Maths', session('errors')->getBag('clash')->first('clash'));
        $this->post(route('one_to_one.store'), ['teacher_id' => $bob->id, 'student_id' => $ali->id, 'confirm_clash' => 1] + $lesson)->assertSessionHasNoErrors();
        // Back to back is fine.
        $this->post(route('one_to_one.store'), ['student_id' => $siti->id, 'start_time' => '18:00', 'end_time' => '19:30'] + $lesson)->assertSessionHasNoErrors();

        // Student form: a new secondary row for Siti with Amy on Wednesday 17:00 clashes with Amy's Maths class.
        $row = ['level' => 'form2', 'subject' => 'Sejarah', 'teacher_id' => $this->amy->id, 'day' => 3, 'start_time' => '17:00', 'monthly_fee' => 150];
        $this->post('/student/update/'.$siti->id, ['name' => 'Siti', 'is_active' => 1, 'new_secondary' => [$row]])->assertSessionHasErrors('clash', null, 'clash');
        $this->assertSame(1, SecondaryClass::count());
        $this->post('/student/update/'.$siti->id, ['name' => 'Siti', 'is_active' => 1, 'new_secondary' => [$row], 'confirm_clash' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, SecondaryClass::count());

        // A make-up on that Wednesday at 17:00 (teacher Amy, student Ali).
        $lines = \App\Support\ClassClash::onDate($this->amy->id, $ali->id, '2027-03-03', '17:00', '18:30');
        $this->assertCount(1, array_filter($lines, fn ($l) => str_contains($l, 'Secondary Maths')));
        $this->assertSame([], array_values(array_filter(\App\Support\ClassClash::onDate($this->amy->id, null, '2027-03-04', '17:00', '18:30'), fn ($l) => str_contains($l, 'Secondary'))));
    }

    public function test_the_student_form_joins_and_stops_classes_and_the_fee_goes_on_its_own_bill_column(): void
    {
        $march = AccountMonth::create(['month' => '03', 'year' => '2027', 'is_active' => 1]);
        $ali = $this->student('Ali');
        $bill = Account::create(['student_id' => $ali->id, 'account_month_id' => $march->id, 'deposit' => 50, 'total' => 50]);
        $class = $this->makeClass();

        $this->post('/student/update/'.$ali->id, ['name' => 'Ali', 'is_active' => 1, 'secondary_join' => [$class->id]])->assertSessionHasNoErrors();
        $this->assertSame(1, $class->taken());
        $bill->refresh();
        $this->assertEquals(160, $bill->secondary);
        $this->assertNull($bill->one_to_one);
        $this->assertEquals(210, $bill->total);
        $this->assertEquals(160, $ali->monthlyCharges()['secondary']);

        $this->get('/student/index')->assertOk()->assertSee('tb-svc-secondary', false)->assertSee(__('Secondary students'));
        $this->get('/student/index?service=secondary')->assertOk()->assertSee('Ali');
        // His own class is still on the Pick on calendar, marked "In this class".
        $this->get('/student/edit/'.$ali->id)->assertOk()->assertSee(__('In this class'))->assertSee('data-sec-pick="'.$class->id.'"', false);
        $this->get('/student/show/'.$ali->id)->assertOk()->assertSee(__('Secondary classes'))->assertSee('Maths');
        $this->get('/account_month/edit/'.$march->id)->assertOk()->assertSee('Secondary');

        // Receipt line names the class.
        $receipt = \App\Http\Controllers\ReceiptController::receiptData($bill->fresh(), ['secondary']);
        $this->assertStringContainsString('Secondary Class (Maths)', json_encode($receipt));

        // Stop it: the place ends today; the March bill keeps the month (it ran in March).
        $e = SecondaryEnrolment::where('student_id', $ali->id)->first();
        $this->post('/student/update/'.$ali->id, ['name' => 'Ali', 'is_active' => 1, 'secondary_stop' => [$e->id]])->assertSessionHasNoErrors();
        $this->assertSame('2027-03-03', $e->fresh()->end_date->toDateString());
        $this->assertSame(0, $class->taken(today()->addDay()));
    }

    public function test_student_form_rows_join_a_picked_class_or_start_a_new_one(): void
    {
        $class = $this->makeClass(['capacity' => 1]);
        $ali = $this->student('Ali');
        $bob = $this->student('Bob');

        // Picked on the calendar: joins that class.
        $this->post('/student/update/'.$ali->id, ['name' => 'Ali', 'is_active' => 1, 'new_secondary' => [['class_id' => $class->id]]])->assertSessionHasNoErrors();
        $this->assertSame(1, $class->taken());

        // Now full: Bob cannot join it, and nothing of his save is kept.
        $this->post('/student/update/'.$bob->id, ['name' => 'Bobby', 'is_active' => 1, 'new_secondary' => [['class_id' => $class->id]]])->assertSessionHasErrors('secondary_join');
        $this->assertSame('Bob', $bob->fresh()->name);

        // A new class typed in the row: made with Form 4-5 seats, Bob is its first student.
        $row = ['level' => 'form4', 'subject' => 'Physics', 'teacher_id' => $this->amy->id, 'day' => 5, 'start_time' => '14:00', 'monthly_fee' => 180, 'commission_percent' => 40];
        $this->post('/student/update/'.$bob->id, ['name' => 'Bob', 'is_active' => 1, 'new_secondary' => [$row]])->assertSessionHasNoErrors();
        $new = SecondaryClass::where('subject', 'Physics')->first();
        $this->assertSame(6, $new->capacity);
        $this->assertSame('16:00', substr($new->end_time, 0, 5));
        $this->assertSame(1, $new->taken());

        // The same new class typed again for another student: joins it, no second class.
        $cara = $this->student('Cara');
        $this->post('/student/update/'.$cara->id, ['name' => 'Cara', 'is_active' => 1, 'new_secondary' => [['subject' => 'physics'] + $row]])->assertSessionHasNoErrors();
        $this->assertSame(1, SecondaryClass::where('subject', 'Physics')->count());
        $this->assertSame(2, $new->taken());

        $this->get('/student/edit/'.$cara->id)->assertOk()->assertSee(__('Add secondary class'))->assertSee('Physics');
    }

    public function test_teacher_writes_monthly_comments_for_secondary_students(): void
    {
        Carbon::setTestNow('2027-03-10 10:00');
        $class = $this->makeClass(['start_date' => '2027-02-01']);
        $ali = $this->student('Ali');
        $bob = $this->student('Bob'); // not in the class
        SecondaryEnrolment::create(['secondary_class_id' => $class->id, 'student_id' => $ali->id, 'start_date' => '2027-02-01']);

        $this->actingAs($this->amy)->get(route('student_comment.index'))->assertOk()->assertSee('Ali')->assertDontSee('Bob');
        $this->post(route('student_comment.store'), ['comment' => [$ali->id => 'Good work', $bob->id => 'Not mine']])->assertRedirect();
        $this->assertSame(['Good work'], \App\Models\StudentComment::pluck('comment')->all());
        $this->post(route('student_comment.note'), ['student_id' => $ali->id, 'note' => 'Brought homework'])->assertRedirect();
        $this->post(route('student_comment.note'), ['student_id' => $bob->id, 'note' => 'x'])->assertForbidden();
    }

    public function test_teacher_takes_attendance_for_the_whole_class(): void
    {
        $class = $this->makeClass(['start_date' => '2027-02-01']);
        $ali = $this->student('Ali');
        $bob = $this->student('Bob');
        foreach ([$ali, $bob] as $s) {
            SecondaryEnrolment::create(['secondary_class_id' => $class->id, 'student_id' => $s->id, 'start_date' => '2027-02-01']);
        }

        $this->actingAs($this->amy)->get('/attendance/secondary/'.$class->id.'/2027-03-03')->assertOk()->assertSee('Ali')->assertSee('Bob');
        // 9:00: the class starts at 16:00.
        $this->get('/attendance/secondary/'.$class->id.'/2027-03-03')->assertSee('Attended / Absent from 16:00')->assertDontSee('Everyone attended');
        $this->post('/attendance/secondary/'.$class->id.'/2027-03-03', ['status' => [$ali->id => 'present', $bob->id => 'leave']])->assertSessionHas('error');
        $this->assertSame(0, ClassAttendance::count());
        Carbon::setTestNow('2027-03-03 16:00');
        $this->get('/attendance/secondary/'.$class->id.'/2027-03-03')->assertSee('Everyone attended');
        $this->post('/attendance/secondary/'.$class->id.'/2027-03-03', ['status' => [$ali->id => 'present', $bob->id => 'absent']])->assertRedirect();
        $this->assertSame(2, ClassAttendance::where('attendable_type', SecondaryClass::class)->count());

        // Commission: RM160 / 4 lessons x 50% = RM20 for the one student who attended (none for the absent one).
        $detail = \App\Support\Commission::forTeacher($this->amy, 2027, 3);
        $this->assertSame(1, $detail['lessons']->count());
        $this->assertEquals(20, $detail['teaching']);
        $this->assertSame('Ali', $detail['lessons'][0]['student']);

        // Not a class day, or another teacher: no.
        $this->get('/attendance/secondary/'.$class->id.'/2027-03-02')->assertNotFound();
        $this->actingAs($this->user('teacher', 'Other'))->get('/attendance/secondary/'.$class->id.'/2027-03-03')->assertForbidden();

        // The teacher sees the class on My classes, the dashboard and the timetable.
        $this->actingAs($this->amy)->get('/my-classes')->assertOk()->assertSee(__('My secondary classes'))->assertSee('Ali');
        $this->get('/dashboard')->assertOk();
        $this->get('/secondary/timetable')->assertOk()->assertSee('Maths');
        $this->get('/secondary')->assertForbidden();
        // Admin: 1-to-1 and Secondary are separate tabs.
        $this->actingAs($this->admin)->get('/attendance?month=2027-03')->assertOk()->assertDontSee('Maths (Secondary')->assertSee('type=secondary', false);
        $this->get('/attendance?month=2027-03&type=secondary&show=all')->assertOk()->assertSee('Maths')->assertSee('Form 1');
    }

    public function test_classes_of_another_branch_are_hidden(): void
    {
        $class = $this->makeClass();
        $other = Branch::create(['name' => 'Other branch']);
        $otherAdmin = $this->user('admin', 'OtherAdmin', $other->id);
        $this->actingAs($otherAdmin)->get('/secondary/'.$class->id)->assertNotFound();
        $this->get('/secondary')->assertOk()->assertDontSee('Maths');

        // A student of another branch cannot be put in.
        $far = $this->student('Far', $other->id);
        $this->actingAs($this->admin)->post("/secondary/{$class->id}/students", ['student_id' => $far->id, 'start_date' => '2027-03-03'])->assertNotFound();
    }
}

/** Small helper so a test can enrol without going through HTTP. */
class SecondaryClassControllerJoin
{
    public static function run(Student $s, SecondaryClass $c): void
    {
        $error = \App\Http\Controllers\SecondaryClassController::join($s, $c);
        if ($error) {
            throw new \RuntimeException($error);
        }
    }
}
