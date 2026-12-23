<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The side menu: daily work first, master settings last; each role sees only its own lines. */
class MenuOrderTest extends TestCase
{
    use RefreshDatabase;

    private function menu(string $role): array
    {
        $user = new User(['name' => 'U', 'username' => $role.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $user->branch_id = $role === 'superadmin' ? null : Branch::orderBy('id')->value('id');
        $user->save();
        $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
        preg_match_all('~<(?:h6 class="tb-nav-heading"|span class="nav-link-text")>([^<]+)<~', $html, $m);

        return array_map('html_entity_decode', $m[1]);
    }

    public function test_superadmin_menu(): void
    {
        $this->assertSame(['Dashboard',
            'Daily', 'Attendance', 'Bath, lunch & tea break', 'Transport', 'Make-up classes',
            'Students', 'Students', '1-to-1 classes', '1-to-1 timetable', 'Secondary classes', 'Secondary timetable', 'Student results',
            'Accounts', 'Monthly fees', 'Other income', 'Expenses', 'Bank accounts',
            'Teachers', 'Teachers', 'Payroll', 'Leave applications',
            'Reports', 'Reports', 'Branch performance', 'Activity log',
            'Master settings', 'Branches', 'Admins', 'Transfers', 'Schools', 'Banks'], $this->menu('superadmin'));
    }

    public function test_admin_menu(): void
    {
        $this->assertSame(['Dashboard',
            'Daily', 'Attendance', 'Bath, lunch & tea break', 'Transport', 'Make-up classes',
            'Students', 'Students', '1-to-1 classes', '1-to-1 timetable', 'Secondary classes', 'Secondary timetable', 'Student results', 'Schools',
            'Accounts', 'Monthly fees', 'Other income', 'Expenses', 'Bank accounts',
            'Teachers', 'Teachers', 'Payroll', 'Leave applications'], $this->menu('admin'));
    }

    public function test_teacher_menu(): void
    {
        $this->assertSame(['Dashboard', 'Attendance', 'Attendance', 'Classes', 'My classes', 'Timetable', 'Students', 'Student comments', 'Student results', 'Me', 'My leave', 'My payslips'], $this->menu('teacher'));
    }
}
