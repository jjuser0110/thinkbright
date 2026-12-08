<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\User;
use App\Support\ParentLogin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/** Admin: parent logins, from the student page (see ParentLogin). */
class ParentAccountController extends Controller
{
    /** Create the login of parent 1 or 2 of a student, or link the student to it if it exists. */
    public function store(Request $request, Student $student)
    {
        $which = $request->validate(['which' => ['required', Rule::in(['1', '2'])]])['which'];
        $login = ParentLogin::link($student, $which);
        if (is_string($login)) {
            return back()->with('error', $login);
        }

        return back()->with('success', __('Parent login ready for :name.', ['name' => $login['name']]))
            ->with('parent_logins', [$login]);
    }

    public function resetPassword(Student $student, int $parent)
    {
        $parent = $student->parents()->findOrFail($parent);
        // Back to the first password (last 6 digits of the phone); the parent must change it again.
        $password = User::initialParentPassword($parent->username);
        $parent->forceFill(['password' => Hash::make($password), 'must_change_password' => true])->save();

        return back()->with('success', __('New password for :name.', ['name' => $parent->name]))
            ->with('parent_logins', [['username' => $parent->username, 'password' => $password, 'name' => $parent->name]]);
    }

    /** Remove this student from a parent login (the login itself stays). */
    public function unlink(Student $student, int $parent)
    {
        $student->parents()->detach($parent);

        return back()->with('success', __('Removed.'));
    }
}
