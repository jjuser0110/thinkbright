<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Staff and students are never deleted, only set to Inactive: their records must stay. */
class NoDeletePeopleTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_and_students_cannot_be_deleted_only_set_inactive(): void
    {
        $person = fn (string $name, string $role, ?int $branch) => User::forceCreate(['name' => $name, 'username' => $role.'_'.uniqid(), 'role' => $role,
            'is_active' => 1, 'password' => 'x', 'branch_id' => $branch]);
        $amy = $person('Amy Teacher', 'teacher', Branch::orderBy('id')->value('id'));
        $this->actingAs($person('Boss', 'admin', $amy->branch_id));
        $kid = Student::create(['name' => 'Kid One', 'is_active' => 1]);

        $this->assertFalse(Route::has('user.destroy'));
        $this->assertFalse(Route::has('student.destroy'));
        $this->get('/user/destroy/'.$amy->id)->assertNotFound();
        $this->get('/student/destroy/'.$kid->id)->assertNotFound();
        $this->assertModelExists($amy);
        $this->assertNotSoftDeleted($kid);
        foreach ([route('user.index'), route('user.show', $amy), route('user.edit', $amy), route('student.index'), route('student.show', $kid), route('student.edit', $kid)] as $page) {
            $this->get($page)->assertOk()->assertDontSee('/user/destroy', false)->assertDontSee('/student/destroy', false);
        }

        // Inactive is the way out, on both forms.
        $this->get(route('user.edit', $amy))->assertSee('name="is_active"', false)->assertSee('Inactive');
        $this->get(route('student.edit', $kid))->assertSee('name="is_active"', false)->assertSee('Inactive');
        $this->post(route('user.update', $amy), ['name' => 'Amy Teacher', 'is_active' => 0])->assertSessionHasNoErrors();
        $this->post(route('student.update', $kid), ['name' => 'Kid One', 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertSame(0, (int) $amy->fresh()->is_active);
        $this->assertSame(0, (int) $kid->fresh()->is_active);
    }
}
