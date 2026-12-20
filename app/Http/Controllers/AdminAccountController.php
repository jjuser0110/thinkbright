<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\User;
use App\Support\ActivityRecorder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Admin logins (superadmin only): name, username, password, status and the branches they look after.
 * No pay or teacher details. This is the only page that can make an admin.
 */
class AdminAccountController extends Controller
{
    public function index()
    {
        return view('admin_account.index', [
            'admins' => User::allBranches()->where('role', 'admin')->orderByDesc('is_active')->orderBy('name')->get(),
            'branches' => Branch::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function create()
    {
        return view('admin_account.form', ['admin' => new User(['is_active' => 1]), 'branches' => Branch::options(), 'picked' => []]);
    }

    public function store(Request $request)
    {
        $this->save($request, new User());

        return redirect()->route('admin_account.index')->with('success', __('Admin added.'));
    }

    public function edit(int $id)
    {
        $admin = $this->admin($id);
        $picked = $admin->branchIds();

        return view('admin_account.form', ['admin' => $admin, 'picked' => $picked,
            'branches' => Branch::where('is_active', true)->orWhereIn('id', $picked)->orderBy('name')->get()]);
    }

    public function update(Request $request, int $id)
    {
        $this->save($request, $this->admin($id));

        return redirect()->route('admin_account.index')->with('success', __('Admin saved.'));
    }

    /** Admins only: a teacher, parent or superadmin cannot be opened or changed here. */
    private function admin(int $id): User
    {
        return User::allBranches()->where('role', 'admin')->findOrFail($id);
    }

    private function save(Request $request, User $admin): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users')->ignore($admin->id)],
            'password' => [$admin->exists ? 'nullable' : 'required', 'string', 'min:8', 'max:100', 'different:username'],
            'is_active' => ['required', 'boolean'],
            // More than one branch needs the admin_branch table.
            'branches' => ['required', 'array', 'min:1', ...(User::hasBranchTable() ? [] : ['max:1'])],
            'branches.*' => ['integer', 'distinct', Rule::exists('branches', 'id')->whereNull('deleted_at')],
        ], ['branches.max' => __('Choosing more than one branch needs a database update first.')], ['branches' => __('branch')]);

        DB::transaction(function () use ($data, $admin) {
            $before = $admin->exists ? $admin->branchIds() : [];
            $admin->fill(['name' => $data['name'], 'username' => $data['username'], 'is_active' => $data['is_active']]);
            if (! $admin->exists) {
                $admin->role = 'admin';
            }
            if (! empty($data['password'])) {
                // "Remember me" logins made with the old password end too.
                $admin->forceFill(['password' => Hash::make($data['password']), 'remember_token' => Str::random(60)]);
            }
            $ids = array_map('intval', $data['branches']);
            sort($ids);
            // The branch an admin starts in: kept when it is still ticked.
            $admin->branch_id = in_array((int) $admin->branch_id, $ids, true) ? $admin->branch_id : $ids[0];
            $admin->save();
            $admin->setBranches($ids);
            sort($before);
            if ($before !== $ids) {
                $names = Branch::withTrashed()->pluck('name', 'id');
                $list = fn (array $of) => implode(', ', array_map(fn ($b) => $names[$b] ?? $b, $of)) ?: null;
                ActivityRecorder::note($admin, ['branches' => [$list($before), $list($ids)]]);
            }
        });
    }
}
