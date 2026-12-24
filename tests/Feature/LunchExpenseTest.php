<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Food;
use App\Models\Payment;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Lunch is the one place for lunch spending; the caterer is paid for many days at once (LunchCatererTest). */
class LunchExpenseTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $this->admin->branch_id = Branch::orderBy('id')->value('id');
        $this->admin->save();
        $this->actingAs($this->admin);
    }

    public function test_saving_lunch_takes_no_money_from_the_bank_and_food_page_goes_to_lunch(): void
    {
        \Carbon\Carbon::setTestNow('2026-12-08 18:00');
        $maybank = BankAccount::create(['bank_id' => 1, 'account_name' => 'Centre', 'capital' => 0, 'amount' => 0]);

        $this->get(route('food.index'))->assertRedirect(route('lunch.index'));
        $this->get(route('dashboard'))->assertDontSee(route('food.index'));
        $this->get(route('lunch.index', ['date' => '2026-12-08']))->assertOk()->assertDontSee('name="bank_account_id"', false)->assertSee('Pay caterer');

        $this->post(route('lunch.store'), ['date' => '2026-12-08', 'extra_sets' => 10, 'price_per_set' => 6, 'bank_account_id' => $maybank->id])->assertRedirect();
        $this->assertSame(60.0, (float) Payment::where('category', 'lunch')->sole()->amount);
        $this->assertSame(0, Transaction::count());   // the caterer is paid later, many days at once
        $this->assertSame(0.0, (float) $maybank->fresh()->amount);
        \Carbon\Carbon::setTestNow();
    }

    public function test_lunch_is_several_foods_each_with_sets_and_price(): void
    {
        $this->post(route('lunch.store'), ['date' => '2026-12-08', 'extra_sets' => 30, 'bank_account_id' => '', 'items' => [
            ['name' => 'Economy rice', 'sets' => 20, 'price' => 5],
            ['name' => 'Chicken rice', 'sets' => 10, 'price' => 6.5],
            ['name' => '', 'sets' => '', 'price' => ''],   // empty line ignored
        ]])->assertRedirect();
        $expense = Payment::where('category', 'lunch')->sole();
        $this->assertSame(165.0, (float) $expense->amount);   // 20 x 5 + 10 x 6.50
        $this->assertStringContainsString('Economy rice 20, Chicken rice 10', $expense->title);

        // Next day starts with the same foods and prices, sets empty.
        $this->get(route('lunch.index', ['date' => '2026-12-09']))->assertOk()
            ->assertSee('value="Economy rice"', false)->assertSee('value="6.5"', false)->assertSee('<th>Item</th>', false)->assertSee('Add Item')->assertDontSee('What was bought')->assertDontSee('other foods are taken');
    }

    public function test_days_missed_at_the_end_of_last_month_fill_in_too(): void
    {
        \Carbon\Carbon::setTestNow('2026-12-28 12:00');   // Monday
        $teacher = function (string $name, ?string $joined) {
            $t = new User(['name' => $name, 'username' => $name.uniqid(), 'role' => 'teacher', 'is_active' => 1, 'password' => 'x', 'join_date' => $joined]);
            $t->branch_id = $this->admin->branch_id;
            $t->save();

            return $t;
        };
        $tina = $teacher('Tina', '2026-01-01');
        $this->post(route('lunch.store'), ['date' => '2026-12-28', 'teacher_ids' => [$tina->id], 'price_per_set' => 5]);

        // Nobody opens the system on 29, 30 and 31 December; a teacher and a student start in January.
        \Carbon\Carbon::setTestNow('2027-01-04 09:00');   // Monday
        $new = $teacher('New', '2027-01-04');
        $student = \App\Models\Student::create(['name' => 'Newkid', 'is_active' => 1, 'lunch' => 1, 'lunch_fee' => 100, 'tea_break' => 1, 'tea_break_fee' => 50]);
        $this->get(route('dashboard'))->assertOk();
        $days = \App\Models\LunchDay::orderBy('date')->get()->keyBy(fn ($d) => $d->date->toDateString());
        $this->assertSame(['2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31', '2027-01-01', '2027-01-04'], $days->keys()->all());
        $this->assertSame([[$tina->id], []], [$days['2026-12-31']->teacher_ids, $days['2026-12-31']->student_ids]);
        $this->assertSame([$student->id], $days['2027-01-04']->student_ids);
        $this->assertSame([[], [$student->id]], [$days['2026-12-31']->tea_break['students'], $days['2027-01-04']->tea_break['students']]);
        $this->assertSame(20.0, (float) Payment::where('category', 'lunch')->where('month', '12')->where('year', '2026')->sum('amount'));   // 4 days x RM5, in December

        // Only what follows the last day recorded: an older gap, or a month never used, stays as it is.
        \App\Models\LunchDay::whereDate('date', '2026-12-29')->delete();
        $this->get(route('dashboard'));
        $this->assertNull(\App\Models\LunchDay::whereDate('date', '2026-12-29')->first());
        \Carbon\Carbon::setTestNow();
    }

    public function test_school_days_fill_in_by_themselves_from_last_lunch(): void
    {
        \Carbon\Carbon::setTestNow('2026-12-09 12:00');   // Wednesday
        $bank = BankAccount::create(['bank_id' => 1, 'account_name' => 'Centre', 'capital' => 0, 'amount' => 0]);
        $teacher = new User(['name' => 'Tina', 'username' => 'tina_'.uniqid(), 'role' => 'teacher', 'is_active' => 1, 'password' => 'x']);
        $teacher->branch_id = $this->admin->branch_id;
        $teacher->save();
        // Monday 7 Dec saved by hand: economy rice for everyone + 2 chicken rice.
        $this->post(route('lunch.store'), ['date' => '2026-12-07', 'teacher_ids' => [$teacher->id], 'extra_sets' => 2, 'bank_account_id' => $bank->id, 'items' => [
            ['name' => 'Economy rice', 'sets' => 1, 'price' => 5], ['name' => 'Chicken rice', 'sets' => 2, 'price' => 6],
        ]]);

        $this->get(route('dashboard'))->assertOk();
        $days = \App\Models\LunchDay::orderBy('date')->get();
        $this->assertSame(['2026-12-07', '2026-12-08', '2026-12-09'], $days->map(fn ($d) => $d->date->toDateString())->all());
        $tue = $days->firstWhere(fn ($d) => $d->date->toDateString() === '2026-12-08');
        $this->assertTrue($tue->is_auto);
        // A saved day says so (Save comes back only after a change); a day not saved yet keeps the Save button.
        $this->get(route('lunch.index', ['date' => '2026-12-08']))->assertSee('Saved automatically')->assertSee('Save changes')->assertDontSee('Save lunch & tea break');
        $this->get(route('lunch.index', ['date' => '2026-12-07']))->assertSee('id="lunch-saved"', false)->assertDontSee('Saved automatically')->assertDontSee('Save lunch & tea break');
        $this->get(route('lunch.index', ['date' => '2026-12-10']))->assertSee('Save lunch & tea break')->assertDontSee('id="lunch-saved"', false);
        $this->assertSame([$teacher->id], $tue->teacher_ids);
        $this->assertSame('Chicken rice', collect($tue->items)->last()['name']);
        $this->assertSame(12.0, (float) $tue->total);   // 1 person - 2 chicken rice = 0 economy; 2 x 6
        $this->assertFalse($days->firstWhere(fn ($d) => $d->date->toDateString() === '2026-12-07')->is_auto);
        $this->assertSame(17.0 + 12.0 * 2, (float) Payment::where('category', 'lunch')->sum('amount'));   // Mon by hand 17, Tue + Wed auto 12 each
        $this->assertSame(0, Transaction::count());   // no daily bank payment

        $this->get(route('lunch.index', ['date' => '2026-12-08']))->assertSee('Auto');
        // Saving a day by hand makes it a normal day; switching off stops it.
        $this->post(route('lunch.auto'), ['lunch_auto' => 0]);
        \App\Models\LunchDay::whereDate('date', '2026-12-09')->delete();
        $this->get(route('dashboard'));
        $this->assertNull(\App\Models\LunchDay::whereDate('date', '2026-12-09')->first());
        \Carbon\Carbon::setTestNow();
    }

    public function test_old_food_rows_become_lunch_expenses_once(): void
    {
        $food = Food::create(['month' => '11', 'year' => '2026', 'date_of_food' => '2026-11-20', 'item' => 'Chicken 3kg', 'total' => 36.40]);
        $migration = require database_path('migrations/2026_12_09_110000_move_food_into_lunch_expenses.php');
        $migration->up();
        $migration->up();   // safe to run again

        $moved = Payment::where('category', 'lunch')->get();
        $this->assertCount(1, $moved);
        $this->assertSame('Lunch: Chicken 3kg (20/11/2026)', $moved[0]->title);
        $this->assertSame(36.4, (float) $moved[0]->amount);
        $this->assertSame('11', (string) $moved[0]->month);
        $this->assertSoftDeleted('food', ['id' => $food->id]);   // kept, not counted twice
    }

    public function test_expense_categories(): void
    {
        $this->get(route('payment.create'))->assertOk()
            ->assertSee('Rent')->assertSee('Water')->assertSee('Electricity')->assertSee('Internet &amp; phone', false)->assertSee('Stationery')->assertSee('Services &amp; repairs', false)
            ->assertDontSee('value="utilities"', false)->assertDontSee('value="driver"', false);
        $driver = Payment::create(['month' => '11', 'year' => '2026', 'title' => 'Ah Seng', 'amount' => 1500, 'category' => 'driver']);
        (require database_path('migrations/2026_12_09_120000_merge_driver_expenses_into_transport.php'))->up();
        $this->assertSame('transport', $driver->fresh()->category);
        $old = Payment::create(['month' => '11', 'year' => '2026', 'title' => 'TNB', 'amount' => 90, 'category' => 'utilities']);
        $this->assertSame('Utilities', $old->categoryLabel());
    }
}
