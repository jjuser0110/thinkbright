<?php

namespace Tests\Feature;

use App\Http\Controllers\ReceiptController;
use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\DaycareAttendance;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Support\LunchList;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Bath & Lunch, Bath, Lunch and Tea break: any mix, each with its own monthly price. */
class FourServicesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-09 10:00');   // a Wednesday; December 2026 has 23 school days
        $admin = new User(['name' => 'Admin', 'username' => 'adm', 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();
        $this->actingAs($admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function student(string $name, array $more): Student
    {
        return Student::create($more + ['name' => $name, 'is_active' => 1]);
    }

    private function bill(Student $student, string $mm = '12', string $yyyy = '2026'): Account
    {
        $month = AccountMonth::firstOrCreate(['month' => $mm, 'year' => $yyyy], ['is_active' => 1]);

        return Account::create(['student_id' => $student->id, 'account_month_id' => $month->id, 'total' => 0]);
    }

    public function test_form_saves_any_mix_and_a_price_is_needed(): void
    {
        $this->get(route('student.create'))->assertOk()->assertSee('name="bath"', false)->assertSee('name="lunch"', false)->assertSee('name="tea_break"', false);
        $this->post(route('student.store'), ['name' => 'Ali', 'is_active' => 1, 'bath' => 1, 'tea_break' => 1, 'tea_break_fee' => 0])
            ->assertSessionHasErrors(['bath_fee' => 'Type the price.', 'tea_break_fee' => 'Type the price.']);
        $this->post(route('student.store'), ['name' => 'Ali', 'is_active' => 1, 'bath_lunch' => 1, 'bath_lunch_fee' => 160, 'lunch' => 1, 'lunch_fee' => 90, 'tea_break' => 1, 'tea_break_fee' => 30])
            ->assertSessionHasNoErrors();
        $ali = Student::where('name', 'Ali')->firstOrFail();
        $this->assertSame([true, false, true, true], [$ali->bath_lunch, $ali->bath, $ali->lunch, $ali->tea_break]);
        $this->assertSame(280.0, (float) $ali->monthlyCharges()['total']);

        // Quick switch on the list: no price yet -> the form asks for it; with a price it just switches.
        $this->post(route('student.service', $ali), ['service' => 'bath'])->assertRedirect(route('student.edit', $ali));
        $this->assertFalse($ali->fresh()->bath);
        $this->post(route('student.service', $ali), ['service' => 'tea_break']);
        $this->assertFalse($ali->fresh()->tea_break);
        $this->assertSame('30.00', $ali->fresh()->tea_break_fee);
    }

    public function test_bill_and_receipt_have_each_service_less_absent_days(): void
    {
        Setting::set('bill_by_attendance', 1);
        $ali = $this->student('Ali', ['bath' => 1, 'bath_fee' => 69, 'tea_break' => 1, 'tea_break_fee' => 23]);
        $old = $this->student('Old', ['bath_lunch' => 1, 'bath_lunch_fee' => 160]);
        // Fees are paid in advance: a December day off comes off January's bill.
        $bill = $this->bill($ali, '01', '2027');
        $oldBill = $this->bill($old, '01', '2027');
        DaycareAttendance::create(['student_id' => $ali->id, 'date' => '2026-12-08', 'status' => 'absent']);
        \App\Support\BillRefresh::account($bill->fresh());
        \App\Support\BillRefresh::account($oldBill->fresh());
        $this->assertEquals(88, $bill->fresh()->food);       // 69 - 3 + 23 - 1
        $this->assertEquals(160, $oldBill->fresh()->food);   // Bath & Lunch as before

        // The bill page: one column each, the total unchanged.
        $cells = function () use ($bill) {
            preg_match_all('/id="row-(\d+)"|data-field="(food|bath|lunch|tea_break)" data-value="([^"]*)"/', $this->get(route('account_month.edit', $bill->account_month_id))->assertOk()->getContent(), $m, PREG_SET_ORDER);
            $out = [];
            foreach ($m as $x) {
                if ($x[1] !== '') { $row = (int) $x[1]; } elseif ($x[3] !== '') { $out[$row][$x[2]] = (float) $x[3]; }
            }

            return $out;
        };
        $this->assertEquals([$bill->id => ['bath' => 66, 'tea_break' => 22], $oldBill->id => ['food' => 160]], $cells());

        [$receipt] = ReceiptController::receiptData($bill->fresh(), ['food']);
        $this->assertEquals([['item_name' => 'Bath - leave Dec 2026 (1 day) -RM3.00', 'cost' => '66.00'], ['item_name' => 'Tea Break - leave Dec 2026 (1 day) -RM1.00', 'cost' => '22.00']], $receipt['item']);
        $this->assertEquals(88, $receipt['total']);
        // An amount changed by hand stays one line.
        $bill->fresh()->update(['food' => 50]);
        [$receipt] = ReceiptController::receiptData($bill->fresh(), ['food']);
        $this->assertCount(1, $receipt['item']);
        $this->assertEquals(50, $receipt['total']);
        $bill->fresh()->update(['paid' => now()]);   // paid bills are never worked out again
        $this->assertEquals(['food' => 50], $cells()[$bill->id]);
    }

    public function test_daily_counts_and_only_lunch_eaters_on_the_lunch_list(): void
    {
        $this->student('Both', ['bath_lunch' => 1]);
        $this->student('Twice', ['bath_lunch' => 1, 'lunch' => 1, 'lunch_fee' => 90]);
        $lunch = $this->student('Luncher', ['lunch' => 1, 'lunch_fee' => 90]);
        $this->student('Bather', ['bath' => 1, 'bath_fee' => 80]);
        $tea = $this->student('Teatime', ['tea_break' => 1, 'tea_break_fee' => 30]);

        $s = LunchList::suggested(today());
        $this->assertSame(['Both', 'Luncher', 'Twice'], $s['students']->pluck('name')->all());
        $this->assertSame(3, LunchList::people(today())['count']);   // Twice takes Bath & Lunch and Lunch: still one meal
        $care = LunchList::careFor(today());
        $this->assertSame(['Bather', 'Both', 'Twice'], $care['bath']->pluck('name')->all());
        $this->assertSame(['Teatime'], $care['tea_break']->pluck('name')->all());
        DaycareAttendance::create(['student_id' => $tea->id, 'date' => today()->toDateString(), 'status' => 'leave']);
        $this->assertCount(0, LunchList::careFor(today())['tea_break']);
        $this->assertCount(0, LunchList::careFor(Carbon::parse('2026-12-12'))['bath']);   // Saturday

        // A monthly Lunch student is never charged for a single lunch as well.
        $bill = $this->bill($lunch);
        $this->post(route('lunch.store'), ['date' => today()->toDateString(), 'student_ids' => [$lunch->id], 'price_per_set' => 5])->assertRedirect();
        \App\Support\BillRefresh::student($lunch);
        $this->assertEquals(90, $bill->fresh()->food);

        foreach ([route('dashboard'), route('lunch.week'), route('student.index'), route('student.show', $tea)] as $url) {
            $this->get($url)->assertOk()->assertSee('Tea break');
        }
        // The lunch pages have a Bath tab to look at (Bath and Bath & Lunch, less those on leave); the dashboard counts them.
        $this->get(route('lunch.index'))->assertOk()->assertSee('<span data-tab-count="bath">3</span>', false)->assertSeeInOrder(['1. Bather', '2. Both', '3. Twice'])->assertSee('Bath, lunch &amp; tea break</h1>', false);
        $this->get(route('lunch.week'))->assertDontSee('Bather')->assertSee('Bath, lunch &amp; tea break</h1>', false);
        $this->get(route('lunch.week', ['tab' => 'bath']))->assertOk()->assertSeeInOrder(['1. Bather', '2. Both', '3. Twice'])->assertDontSee('Luncher');
        $this->get(route('dashboard'))->assertSeeInOrder(['tb-counts', '>Bath</span>', 'tb-stat-value">3<'], false);
        $this->get(route('lunch.index', ['date' => today()->addWeek()->toDateString()]))->assertOk()->assertSee('<span id="tea-count">1</span>', false);
        $this->get(route('student.index', ['service' => 'bath']))->assertSee('Bather')->assertSee('Both')->assertDontSee('Luncher');
    }
}
