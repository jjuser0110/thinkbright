<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Handling teacher: a searchable list of the same branch's teachers; another branch's teacher is refused (one already set stays). */
class HandlingTeacherBranchTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $name, string $role, int $branch, ?int $handler = null): User
    {
        $u = new User(['name' => $name, 'username' => strtolower($name).'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x', 'handling_teacher_id' => $handler]);
        $u->branch_id = $branch;
        $u->save();

        return $u;
    }

    public function test_only_teachers_of_the_same_branch_can_handle(): void
    {
        $main = Branch::orderBy('id')->value('id');
        $other = Branch::create(['name' => 'Puchong', 'is_active' => true])->id;
        $admin = $this->user('Admin', 'admin', $main);
        $lim = $this->user('Lim', 'teacher', $main);
        $far = $this->user('Faraway', 'teacher', $other);
        $amy = $this->user('Amy', 'teacher', $main);
        $save = fn (array $d) => $this->post(route('user.update', $amy), ['name' => 'Amy', 'is_active' => 1] + $d);

        $this->actingAs($admin)->get(route('user.edit', $amy))->assertOk()
            ->assertSee('tb-select2')->assertSee('>Lim<', false)->assertDontSee('Faraway');
        $save(['handling_teacher_id' => $far->id])->assertSessionHasErrors('handling_teacher_id');
        $save(['handling_teacher_id' => $lim->id])->assertSessionHasNoErrors();
        $this->assertSame($lim->id, $amy->fresh()->handling_teacher_id);
    }

    public function test_a_handling_teacher_already_set_from_another_branch_stays_and_is_marked(): void
    {
        $main = Branch::orderBy('id')->value('id');
        $other = Branch::create(['name' => 'Puchong', 'is_active' => true])->id;
        $admin = $this->user('Admin', 'admin', $main);
        $far = $this->user('Faraway', 'teacher', $other);
        $amy = $this->user('Amy', 'teacher', $main, $far->id);

        $this->actingAs($admin)->get(route('user.edit', $amy))->assertOk()
            ->assertSee('Faraway ('.__('other branch: :name', ['name' => 'Puchong']).')', false);
        $this->post(route('user.update', $amy), ['name' => 'Amy', 'is_active' => 1, 'handling_teacher_id' => $far->id])->assertSessionHasNoErrors();
        $this->assertSame($far->id, $amy->fresh()->handling_teacher_id);
    }
}
