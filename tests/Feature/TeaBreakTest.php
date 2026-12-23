<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\DaycareAttendance;
use App\Models\LunchDay;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Support\FeeBreakdown;
use App\Support\LunchList;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tea break is ticked on the lunch page: who has it and how many portions, and what those who do not pay monthly are charged. */
class TeaBreakTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 09:00');   // Tuesday
        $this->branch = Branch::orderBy('id')->first();
        $this->teacher = $this->user('teacher', 'Teacher T');
        $this->actingAs($this->user('admin', 'Admin'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, string $name): User
    {
        $u = new User(['name' => $name, 'username' => $role.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $u->branch_id = $this->branch->id;
        $u->save();

        return $u;
    }

    private function student(string $name, array $more = [], ?int $branch = null): Student
    {
        $s = new Student($more + ['name' => $name, 'is_active' => 1]);
        $s->branch_id = $branch ?? $this->branch->id;
        $s->save();

        return $s;
    }

    private function save(array $more): void
    {
        $this->post(route('lunch.store'), $more + ['date' => '2026-12-08', 'items' => [['name' => 'Rice', 'sets' => 1, 'price' => 5]]])->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_ticks_are_kept_and_change_no_expense(): void
    {
        $tea = ['tea_break' => 1, 'tea_break_fee' => 30];
        $ali = $this->student('Ali', $tea);
        $bala = $this->student('Bala', $tea);
        $chong = $this->student('Chong');
        $elsewhere = $this->student('Elsewhere', $tea, Branch::create(['name' => 'Other', 'is_active' => 1])->id);
        DaycareAttendance::create(['student_id' => $bala->id, 'date' => '2026-12-08', 'status' => 'leave']);

        // Not saved yet: those who pay for it, less those on leave.
        $this->assertSame(['Ali'], LunchList::tea(today())['students']->pluck('name')->all());
        $html = $this->get(route('lunch.index'))->assertOk()->assertSee('<span id="tea-count">1</span>', false)->assertSee('Students (paid) <span id="tea-students">', false)->getContent();
        $this->assertMatchesRegularExpression('~id="ts'.$ali->id.'"\s+checked~', $html);
        $this->assertDoesNotMatchRegularExpression('~id="ts'.$bala->id.'"\s+checked~', $html);

        // Today: not Ali, but Chong, a teacher and 2 extra = 4 portions. Another branch's student is left out.
        $this->save(['tea' => 1, 'tea_student_ids' => [$chong->id, $elsewhere->id], 'tea_teacher_ids' => [$this->teacher->id], 'tea_extra' => 2, 'tea_prices' => [$chong->id => 0]]);
        $t = LunchList::tea(today());
        $this->assertSame([['Chong'], ['Teacher T'], 2, 4, true], [$t['students']->pluck('name')->all(), $t['teachers']->pluck('name')->all(), $t['extra'], $t['count'], $t['saved']]);
        $this->assertEquals(5, LunchDay::first()->total);
        $this->assertEquals(5, Payment::where('category', 'lunch')->sum('amount'));
        $this->assertSame(0, LunchDay::first()->sets());   // nobody was ticked for lunch
        $this->get(route('lunch.index'))->assertSee('<span id="tea-count">4</span>', false);
        $this->get(route('lunch.week'))->assertOk()->assertDontSee('1. Chong')->assertDontSee('portions');   // the Lunch tab
        $this->get(route('lunch.week', ['tab' => 'tea']))->assertOk()->assertSeeInOrder(['portions', '1. Chong', '2. Teacher T', 'Extra: 2']);

        // The tab stays after a save, and only that list is shown; the other one is still in the form.
        $this->post(route('lunch.store'), ['date' => '2026-12-08', 'tab' => 'tea', 'items' => [['name' => 'Rice', 'sets' => 1, 'price' => 5]]])
            ->assertRedirect(route('lunch.index', ['date' => '2026-12-08', 'tab' => 'tea']));
        $html = $this->get(route('lunch.index', ['tab' => 'tea']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~<div class="card" data-pane="lunch"\s+hidden~', $html);
        $this->assertMatchesRegularExpression('~<div class="card" data-pane="tea"\s*>~', $html);
        $this->get(route('dashboard'))->assertOk()->assertSeeInOrder(['tb-counts', '>Tea break</span>', 'tb-stat-value">4<'], false);

        // A save without the tea list leaves it; nobody ticked is kept as nobody.
        $this->save([]);
        $this->assertSame(4, LunchList::tea(today())['count']);
        $this->save(['tea' => 1]);
        $this->assertSame([0, true], [LunchList::tea(today())['count'], LunchList::tea(today())['saved']]);
        $this->post(route('lunch.store'), ['date' => '2026-12-08', 'tea' => 1, 'tea_extra' => -1])->assertSessionHasErrors('tea_extra');
    }

    public function test_someone_else_is_charged_the_typed_price_on_an_open_bill(): void
    {
        $dec = AccountMonth::create(['month' => '12', 'year' => '2026', 'is_active' => 1, 'branch_id' => $this->branch->id]);
        $jan = AccountMonth::create(['month' => '01', 'year' => '2027', 'is_active' => 1, 'branch_id' => $this->branch->id]);
        $chong = $this->student('Chong');
        $feb = AccountMonth::create(['month' => '02', 'year' => '2027', 'is_active' => 1, 'branch_id' => $this->branch->id]);
        $bills = collect([$dec, $jan, $feb])->map(fn ($m) => Account::create(['student_id' => $chong->id, 'account_month_id' => $m->id]));
        $food = fn () => $bills->map(fn ($b) => (float) $b->fresh()->food)->all();

        $this->post(route('lunch.store'), ['date' => '2026-12-08', 'tea' => 1, 'tea_student_ids' => [$chong->id]])->assertSessionHasErrors('tea_prices');
        $this->save(['tea' => 1, 'tea_student_ids' => [$chong->id], 'tea_prices' => [$chong->id => 3], 'student_ids' => [$chong->id], 'lunch_prices' => [$chong->id => 6]]);
        // Fees are paid in advance: what he ate in December goes on January's bill.
        $this->assertStringContainsString('Added to the bill: Chong · Lunch RM6.00 (Jan 2027), Chong · Tea break RM3.00 (Jan 2027).', session('success'));
        $this->assertSame([0.0, 9.0, 0.0], $food());
        $this->assertSame(['lunch' => 6.0, 'tea_break' => 3.0], FeeBreakdown::foodParts($bills[1]->fresh()));
        $this->get(route('account_month.edit', $jan))->assertOk()->assertSee('"meals_total":6', false)->assertSee('title="8/12 RM6.00"', false);
        [$receipt, $printed] = \App\Http\Controllers\ReceiptController::receiptData($bills[1]->fresh(), ['food']);
        $this->assertSame([['Lunch (8/12)', '6.00'], ['Tea Break (8/12)', '3.00']], array_map('array_values', $receipt['item']));
        $this->assertSame('Lunch,Tea Break,', $printed);

        // The price can be changed until the bill is paid; then it stays, and new ones go on the next bill.
        $again = fn (float $p, string $d = '2026-12-08') => $this->save(['date' => $d, 'tea' => 1, 'tea_student_ids' => [$chong->id], 'tea_prices' => [$chong->id => $p]]);
        $again(4);
        $this->assertSame([0.0, 4.0, 0.0], $food());
        $bills[1]->fresh()->update(['paid' => now()]);
        $again(9);
        $this->assertEquals(4, LunchDay::first()->charges['tea_break'][$chong->id]['price']);
        $this->get(route('lunch.index'))->assertSee('readonly', false);
        $again(5, '2026-12-09');
        $this->assertSame([0.0, 4.0, 5.0], $food());

        // Taking tea break monthly later adds to it; a day of a month that is over goes on this month's bill.
        $chong->update(['tea_break' => 1, 'tea_break_fee' => 30]);
        \App\Support\BillRefresh::student($chong->fresh());
        $this->assertSame([30.0, 4.0, 35.0], $food());
        Carbon::setTestNow('2027-01-04 09:00');
        $this->save(['date' => '2026-12-30', 'student_ids' => [$chong->id], 'lunch_prices' => [$chong->id => 7]]);
        $this->assertSame([30.0, 4.0, 42.0], $food());
        $this->save(['date' => '2026-12-31', 'student_ids' => [$chong->id], 'lunch_prices' => [$chong->id => 7]]);
        $this->assertSame(['Lunch RM7.00 x 2 (30/12, 31/12)', 'Tea Break', 'Tea Break (9/12)'], array_column(FeeBreakdown::foodLines($bills[2]->fresh()), 'name'));
    }

    public function test_auto_days_take_the_usual_tea_list(): void
    {
        $this->student('Ali', ['tea_break' => 1, 'tea_break_fee' => 30]);
        $this->save(['date' => '2026-12-07', 'tea' => 1, 'tea_extra' => 3]);
        $this->get(route('lunch.index'))->assertOk();   // fills in today
        $day = LunchList::forDate(today());
        $this->assertTrue($day->is_auto);
        $this->assertSame(['Ali'], LunchList::tea(today())['students']->pluck('name')->all());
        $this->assertSame(1, LunchList::tea(today())['count']);   // yesterday's extra is not copied
        $this->assertSame(3, LunchList::tea(Carbon::parse('2026-12-07'))['count']);
    }

    public function test_teachers_follow_the_last_time_it_was_saved(): void
    {
        $amy = $this->user('teacher', 'Amy');
        $names = fn (string $d) => LunchList::tea(Carbon::parse($d))['teachers']->pluck('name')->all();
        $this->assertSame([], $names('2026-12-08'));   // never saved: nobody

        $this->save(['date' => '2026-12-04', 'tea' => 1, 'tea_teacher_ids' => [$this->teacher->id, $amy->id]]);
        \App\Models\LeaveApplication::forceCreate(['user_id' => $amy->id, 'type' => 'annual', 'start_date' => '2026-12-08', 'end_date' => '2026-12-08', 'days' => 1, 'status' => 'approved', 'branch_id' => $this->branch->id]);
        $this->assertSame(['Teacher T'], $names('2026-12-08'));   // Amy is on leave
        $this->assertSame([], $names('2026-12-12'));   // Saturday

        // The days filled in by themselves have them too, and the page shows them ticked.
        $html = $this->get(route('lunch.index', ['tab' => 'tea']))->assertOk()->getContent();
        $this->assertTrue(LunchList::forDate(today())->is_auto);
        $this->assertSame([$this->teacher->id], LunchList::forDate(today())->tea_break['teachers']);
        $this->assertSame(['Amy', 'Teacher T'], $names('2026-12-07'));

        // Another branch has its own; the superadmin sees both together.
        $other = Branch::create(['name' => 'Other', 'is_active' => 1]);
        $far = $this->user('teacher', 'Far');
        $far->forceFill(['branch_id' => $other->id])->save();
        $day = new LunchDay(['date' => '2026-12-03', 'student_ids' => [], 'teacher_ids' => [], 'extra_sets' => 0, 'price_per_set' => 5, 'total' => 0, 'is_auto' => false, 'tea_break' => ['students' => [], 'teachers' => [$far->id]]]);
        $day->branch_id = $other->id;
        $day->save();
        $this->assertSame(['Amy', 'Teacher T'], $names('2026-12-09'));
        $this->actingAs($this->user('superadmin', 'Boss'));
        $this->assertSame(['Amy', 'Far', 'Teacher T'], $names('2026-12-09'));
        $this->actingAs(User::where('role', 'admin')->first());

        // Unticked the next time: that is followed from then on.
        $this->save(['tea' => 1, 'tea_teacher_ids' => [$amy->id]]);
        $this->assertSame(['Amy'], $names('2026-12-09'));
    }
}
