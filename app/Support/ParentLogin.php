<?php

namespace App\Support;

use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Parent logins. The login name is the parent's phone number; the first password is its
 * last 6 digits and must be changed at first login. Brothers and sisters with the same
 * parent phone (in the same branch) are linked to the same login.
 */
class ParentLogin
{
    /**
     * Create the login of parent 1 or 2 of a student, or link the student to it if it exists.
     *
     * @return array{username: string, password: ?string, name: string}|string  the login, or an error message
     */
    public static function link(Student $student, string $which): array|string
    {
        $suffix = $which === '2' ? '_2' : '';
        $phone = $student->{'parent_contact'.$suffix};
        $username = User::phoneUsername($phone);
        if (strlen($username) < 9) {
            return __('Add a valid parent phone number first.');
        }

        $parent = User::allBranches()->where('username', $username)->first();
        if ($parent && ! $parent->isParent()) {
            return __('This phone number is already used by a staff login.');
        }

        // This student and every brother / sister with the same parent phone.
        $family = Student::where('branch_id', $student->branch_id)->get()
            ->filter(fn ($s) => in_array($username, [User::phoneUsername($s->parent_contact), User::phoneUsername($s->parent_contact_2)], true));

        $password = null;
        if (! $parent) {
            $password = User::initialParentPassword($phone);
            $name = $student->{'parent_name'.$suffix} ?: $family->map(fn ($s) => User::phoneUsername($s->parent_contact) === $username ? $s->parent_name : $s->parent_name_2)
                ->filter()->first();
            $parent = new User(['name' => $name ?: __('Parent of :name', ['name' => $student->name]),
                'username' => $username, 'contact' => $phone, 'role' => 'parent', 'is_active' => 1, 'password' => Hash::make($password)]);
            $parent->branch_id = $student->branch_id;
            $parent->must_change_password = true;
            $parent->save();
        }

        $parent->children()->syncWithoutDetaching($family->pluck('id')->push($student->id)->unique()->all());

        return ['username' => $username, 'password' => $password, 'name' => $parent->name];
    }

    /**
     * After a student is saved: a login for each parent phone that has none linked yet.
     *
     * @return array{0: array, 1: array}  [logins made or linked, warnings]
     */
    public static function forNewPhones(Student $student): array
    {
        $linked = $student->parents()->pluck('username')->all();
        $logins = $warnings = [];
        foreach (['1' => $student->parent_contact, '2' => $student->parent_contact_2] as $which => $phone) {
            if (! $phone || in_array(User::phoneUsername($phone), $linked, true)) {
                continue;
            }
            $result = self::link($student, $which);
            if (is_string($result)) {
                $warnings[] = $phone.': '.$result;
            } else {
                $logins[] = $result;
                $linked[] = $result['username'];
            }
        }

        return [$logins, $warnings];
    }
}
