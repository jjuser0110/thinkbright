<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\OneToOneClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Student form shows 1-to-1 fee and commission openly, a running monthly total, and the student page totals. */
class StudentFormFeeTest extends TestCase
{
    use RefreshDatabase;

    public function test_fee_and_commission_visible_and_class_added_from_student_page_returns_there(): void
    {
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();
        $this->actingAs($admin);
        Setting::set('one_to_one_fee', 200);
        Setting::set('one_to_one_lessons', 4);
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1]);
        OneToOneClass::create(['student_id' => $ali->id, 'teacher_id' => $admin->id, 'subject' => 'Maths', 'day' => 2, 'start_time' => '15:00', 'end_time' => '16:30',
            'monthly_fee' => 240, 'commission_percent' => 40, 'start_date' => now()->subMonth(), 'is_active' => true]);

        $html = $this->get(route('student.edit', $ali))->assertOk()
            ->assertSee('Fee per lesson (RM)')->assertSee('data-sum-total', false)->assertSee('data-sum-info', false)->assertSee('data-sum-fee="classes"', false)->assertDontSee('Before cancelled lessons')->assertSee('Daycare services')
            ->assertSee('40% <span class="text-xs text-secondary">(RM 96.00)</span>', false)
            ->assertSee('value="50.00"', false)   // new class row: 200 / 4 lessons per lesson
            ->getContent();

        $this->get(route('student.show', $ali))->assertOk()->assertSee('Teacher commission')->assertSee('Total for running classes')
            ->assertSee(route('one_to_one.create', ['student_id' => $ali->id, 'back' => route('student.show', $ali).'#one-to-one-card']));

        // Added from the student's page: back on the student's page.
        $back = route('student.show', $ali).'#one-to-one-card';
        $this->post(route('one_to_one.store'), ['student_id' => $ali->id, 'teacher_id' => $admin->id, 'subject' => 'English', 'days' => [4], 'day' => 4,
            'start_time' => '17:00', 'end_time' => '18:30', 'start_date' => now()->toDateString(), 'monthly_fee' => 200, 'commission_percent' => 50,
            'is_active' => 1, 'back' => $back, 'confirm_clash' => 1])->assertRedirect($back);
    }
}
