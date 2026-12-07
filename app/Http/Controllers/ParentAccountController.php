<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Admin: parent logins. The login name is the parent's phone number. Brothers and sisters
 * with the same parent phone (in the same branch) are linked to the same login.
 */
class ParentAccountController extends Controller
{
    /** Create the login of parent 1 or 2 of a student, or link the student to it if it exists. */
    public function store(Request $request, Student $student)
    {
        $which = $request->validate(['which' => ['required', Rule::in(['1', '2'])]])['which'];
        $suffix = $which === '2' ? '_2' : '';
        $phone = $student->{'parent_contact'.$suffix};
        $username = User::phoneUsername($phone);
        if (strlen($username) < 9) {
            return back()->with('error', __('Add a valid parent phone number first.'));
        }

        $parent = User::allBranches()->where('username', $username)->first();
        if ($parent && ! $parent->isParent()) {
            return back()->with('error', __('This phone number is already used by a staff login.'));
        }

        $password = null;
        if (! $parent) {
            $password = self::newPassword();
            $parent = new User(['name' => $student->{'parent_name'.$suffix} ?: __('Parent of :name', ['name' => $student->name]),
                'username' => $username, 'contact' => $phone, 'role' => 'parent', 'is_active' => 1, 'password' => Hash::make($password)]);
            $parent->branch_id = $student->branch_id;
            $parent->save();
        }

        // This student and every brother / sister with the same parent phone.
        $children = Student::where('branch_id', $student->branch_id)->get()
            ->filter(fn ($s) => in_array($username, [User::phoneUsername($s->parent_contact), User::phoneUsername($s->parent_contact_2)], true))
            ->pluck('id')->push($student->id);
        $parent->children()->syncWithoutDetaching($children->unique()->all());

        return back()->with('success', __('Parent login ready for :name.', ['name' => $parent->name]))
            ->with('parent_login', ['username' => $username, 'password' => $password]);
    }

    public function resetPassword(Student $student, int $parent)
    {
        $parent = $student->parents()->findOrFail($parent);
        $password = self::newPassword();
        $parent->update(['password' => Hash::make($password)]);

        return back()->with('success', __('New password for :name.', ['name' => $parent->name]))
            ->with('parent_login', ['username' => $parent->username, 'password' => $password]);
    }

    /** Remove this student from a parent login (the login itself stays). */
    public function unlink(Student $student, int $parent)
    {
        $student->parents()->detach($parent);

        return back()->with('success', __('Removed.'));
    }

    /** Short password that is easy to type on a phone (no 0/o, 1/l). */
    private static function newPassword(): string
    {
        $chars = 'abcdefghjkmnpqrstuvwxyz23456789';

        return collect(range(1, 8))->map(fn () => $chars[random_int(0, strlen($chars) - 1)])->implode('');
    }
}
