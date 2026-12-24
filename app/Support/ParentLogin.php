<?php

namespace App\Support;

use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Parent logins. By default the login name is the parent's phone number and the first password its
 * last 6 digits; the admin can type others on the student form, and the parent can change the password.
 * A login is found by its phone number (users.contact), as the username can be anything. Brothers and sisters with the same
 * parent phone (in the same branch) are linked to the same login.
 */
class ParentLogin
{
    /** The parent login of this phone number, in any branch. */
    public static function ofPhone(?string $phone): ?User
    {
        $phone = User::phoneUsername($phone);

        return $phone === '' ? null : User::allBranches()->where('role', 'parent')->orderBy('id')->get()->first(fn ($p) => $p->parentPhone() === $phone);
    }

    /**
     * Create the login of parent 1 or 2 of a student, or link the student to it if it exists.
     *
     * $username / $password: what the admin typed for a new login (empty = the phone number and its last 6 digits).
     *
     * @return array{username: string, password: ?string, name: string}|string  the login, or an error message
     */
    public static function link(Student $student, string $which, ?string $username = null, ?string $password = null): array|string
    {
        $suffix = $which === '2' ? '_2' : '';
        $phone = $student->{'parent_contact'.$suffix};
        $digits = User::phoneUsername($phone);
        if (strlen($digits) < 9) {
            return __('Add a valid parent phone number first.');
        }

        $parent = self::ofPhone($phone);
        $username = $username ?: $digits;
        if (! $parent && ($taken = User::allBranches()->where('username', $username)->first())) {
            return $taken->isParent() || $username !== $digits ? __('This username is already used.') : __('This phone number is already used by a staff login.');
        }

        // This student and every brother / sister with the same parent phone.
        $family = Student::where('branch_id', $student->branch_id)->get()
            ->filter(fn ($s) => in_array($digits, [User::phoneUsername($s->parent_contact), User::phoneUsername($s->parent_contact_2)], true));

        if ($parent) {
            $password = null;   // an existing login keeps its own username and password
        } else {
            $password = $password ?: User::initialParentPassword($phone);
            $name = $student->{'parent_name'.$suffix} ?: $family->map(fn ($s) => User::phoneUsername($s->parent_contact) === $digits ? $s->parent_name : $s->parent_name_2)
                ->filter()->first();
            $parent = new User(['name' => $name ?: __('Parent of :name', ['name' => $student->name]),
                'username' => $username, 'contact' => $phone, 'role' => 'parent', 'is_active' => 1, 'password' => Hash::make($password)]);
            $parent->branch_id = $student->branch_id;
            $parent->save();
        }

        $parent->children()->syncWithoutDetaching($family->pluck('id')->push($student->id)->unique()->all());

        return ['username' => $parent->username, 'password' => $password, 'name' => $parent->name];
    }

    /**
     * A parent phone was changed or removed: the login of the old number no longer sees this student
     * (brothers and sisters who still have the number stay linked). Returns the phones taken off.
     *
     * @param  array  $before  the student's parent phones before saving
     */
    public static function unlinkOld(Student $student, array $before): array
    {
        $digits = fn (array $phones) => array_filter(array_map(fn ($p) => User::phoneUsername($p), $phones));
        $gone = array_diff($digits($before), $digits([$student->parent_contact, $student->parent_contact_2]));
        $old = $gone ? $student->parents()->get()->filter(fn ($p) => in_array($p->parentPhone(), $gone, true)) : collect();
        if ($old->isNotEmpty()) {
            $student->parents()->detach($old->pluck('id')->all());
        }

        return $old->map(fn ($p) => $p->parentPhone())->values()->all();
    }

    /**
     * After a student is saved: a login for each parent phone that has none linked yet, and the
     * username / new password typed for one that is linked already.
     *
     * @param  array  $typed  ['1' => [username, password], '2' => [...]], null = not typed
     * @return array{0: array, 1: array}  [logins made or linked, warnings]
     */
    public static function forNewPhones(Student $student, array $typed = []): array
    {
        $linked = $student->parents()->get()->keyBy(fn ($p) => $p->parentPhone());
        $logins = $warnings = $done = [];
        foreach (['1' => $student->parent_contact, '2' => $student->parent_contact_2] as $which => $phone) {
            $digits = User::phoneUsername($phone);
            if (! $phone || in_array($digits, $done, true)) {
                continue;
            }
            [$username, $password] = $typed[$which] ?? [null, null];
            if ($parent = $linked[$digits] ?? null) {
                $done[] = $digits;
                $parent->username = $username ?: $parent->username;
                if ($password) {
                    // "Remember me" logins made with the old password end too.
                    $parent->forceFill(['password' => Hash::make($password), 'remember_token' => \Illuminate\Support\Str::random(60)]);
                    $logins[] = ['username' => $parent->username, 'password' => $password, 'name' => $parent->name];
                }
                $parent->save();
                continue;
            }
            $result = self::link($student, $which, $username, $password);
            if (is_string($result)) {
                $warnings[] = $phone.': '.$result;
            } else {
                $logins[] = $result;
                $done[] = $digits;
            }
        }

        return [$logins, $warnings];
    }
}
