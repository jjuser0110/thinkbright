<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BranchTransfer;
use App\Models\OneToOneClass;
use App\Models\SecondaryClass;
use App\Models\Student;
use App\Models\TransportAssignment;
use App\Models\User;
use App\Support\BranchContext;
use App\Support\BranchPerformance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

class BranchController extends Controller
{
    /** Tables checked before a branch may be deleted (same list as the branches migration). */
    private const BRANCH_TABLES = [
        'users', 'students', 'account_months', 'accounts', 'payments', 'extra_receiveds',
        'food', 'salaries', 'daycare_timetables', 'one_to_one_classes', 'leave_applications',
        'bank_accounts', 'transactions', 'drivers', 'recurring_expenses', 'secondary_classes', 'lunch_days',
    ];

    // ------------------------------------------------------------ branches (superadmin)

    public function index()
    {
        $branches = Branch::orderBy('name')->get();
        $counts = (new BranchPerformance($branches->pluck('id')->all()))->headCounts();

        return view('branch.index', compact('branches', 'counts'));
    }

    public function create()
    {
        return view('branch.form', ['branch' => new Branch(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        $branch = Branch::create($this->validated($request));

        return redirect()->route('branch.show', $branch)->with('success', __('Branch saved.'));
    }

    public function show(Branch $branch)
    {
        return view('branch.show', [
            'branch' => $branch,
            'staff' => User::ofBranch($branch->id)->teachers()->orderByDesc('is_active')->orderBy('name')->get(),
            'admins' => User::adminsOfBranch($branch->id)->where('is_active', 1)->orderBy('name')->get(),
            'students' => Student::ofBranch($branch->id)->with('school')->orderByDesc('is_active')->orderBy('name')->get(),
            'otherBranches' => Branch::options()->where('id', '!=', $branch->id),
        ]);
    }

    public function edit(Branch $branch)
    {
        return view('branch.form', compact('branch'));
    }

    public function update(Request $request, Branch $branch)
    {
        $branch->update($this->validated($request, $branch));

        return redirect()->route('branch.show', $branch)->with('success', __('Branch saved.'));
    }

    public function destroy(Branch $branch)
    {
        foreach (self::BRANCH_TABLES as $table) {
            if (\Illuminate\Support\Facades\Schema::hasTable($table) && DB::table($table)->where('branch_id', $branch->id)->exists()) {
                return back()->with('error', __('This branch still has records. Move its people to another branch first, or set it to Inactive.'));
            }
        }

        if (User::hasBranchTable() && DB::table('admin_branch')->where('branch_id', $branch->id)->exists()) {
            return back()->with('error', __('An admin still looks after this branch. Untick it on the Admins page first.'));
        }

        $branch->delete();
        if (BranchContext::selectedId() === $branch->id) {
            BranchContext::select(null);
        }

        return redirect()->route('branch.index')->with('success', __('Branch deleted.'));
    }

    /** Choose which branch to work in: the superadmin any (empty = all branches), an admin one of their own. */
    public function switch(Request $request)
    {
        $data = $request->validate(['branch_id' => ['nullable', 'integer', 'exists:branches,id']]);
        $id = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
        abort_unless($request->user()->isSuperadmin() || in_array($id, $request->user()->branchIds(), true), 403);
        BranchContext::select($id);

        // Go back, unless that page shows one record (it may belong to another branch).
        $previous = url()->previous();
        try {
            $route = Route::getRoutes()->match(Request::create($previous));
            $stayable = empty($route->parameters()) && $route->getName() !== 'branch.switch';
        } catch (\Throwable) {
            $stayable = false;
        }

        return redirect($stayable ? $previous : route('dashboard'));
    }

    // ------------------------------------------------------------ transfers (superadmin)

    public function transfer(Request $request)
    {
        $branches = Branch::orderBy('name')->get();

        return view('branch.transfer', [
            'branches' => $branches,
            'activeBranches' => Branch::options(),
            'toId' => $request->integer('to') ?: null,
            'students' => Student::allBranches()->orderBy('name')->get(['id', 'name', 'c_name', 'branch_id', 'is_active'])->groupBy('branch_id'),
            'staff' => User::allBranches()->teachers()->orderBy('name')->get(['id', 'name', 'role', 'branch_id', 'is_active'])->groupBy('branch_id'),
            'history' => BranchTransfer::with(['transferable', 'fromBranch', 'toBranch', 'transferredBy'])->latest()->take(100)->get(),
        ]);
    }

    public function transferStore(Request $request)
    {
        $data = $request->validate([
            'people' => ['required', 'array', 'min:1'],
            'people.*' => ['string', 'regex:/^(student|user):\d+$/'],
            'to_branch_id' => ['required', Rule::exists('branches', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'note' => ['nullable', 'string', 'max:255'],
            'unpaid_bills' => ['nullable', Rule::in(['keep', 'move'])],
        ], [], ['people' => __('students or teachers'), 'to_branch_id' => __('branch')]);

        $to = Branch::findOrFail($data['to_branch_id']);
        $moved = 0;
        $warnings = [];

        foreach ($data['people'] as $item) {
            [$type, $id] = explode(':', $item);
            $person = $type === 'student'
                ? Student::allBranches()->find($id)
                : User::allBranches()->teachers()->find($id);
            if (! $person) {
                continue;
            }
            $from = $person->branch_id;

            if (BranchTransfer::move($person, $to, $data['note'] ?? null, ($data['unpaid_bills'] ?? 'keep') === 'move')) {
                $moved++;
                $warnings = array_merge($warnings, $person instanceof User
                    ? $this->staffLeftBehind($person, $from) : $this->studentLeftBehind($person, $from));
            }
        }

        $back = $request->input('back') === 'branch' && $request->filled('from_branch')
            ? route('branch.show', $request->integer('from_branch'))
            : route('branch.transfer');

        return redirect($back)
            ->with('success', __(':count moved to :branch.', ['count' => $moved, 'branch' => $to->name]))
            ->with('warning', $warnings ? implode(' ', $warnings) : null);
    }

    /** Work a moved staff member still has in their old branch, so the admin can re-assign it. */
    private function staffLeftBehind(User $user, ?int $oldBranchId): array
    {
        if (! $oldBranchId) {
            return [];
        }
        $classes = OneToOneClass::ofBranch($oldBranchId)->where('teacher_id', $user->id)->currentlyActive()->count();
        $notes = [];
        if ($classes) {
            $notes[] = __(':name still teaches :count 1-to-1 class(es) in the old branch.', ['name' => $user->name, 'count' => $classes]);
        }
        $groups = SecondaryClass::ready() ? SecondaryClass::ofBranch($oldBranchId)->where('teacher_id', $user->id)->running()->count() : 0;
        if ($groups) {
            $notes[] = __(':name still teaches :count secondary class(es) in the old branch.', ['name' => $user->name, 'count' => $groups]);
        }

        return $notes;
    }

    /** What a moved student still needs: a new secondary class (a group stays in its branch) and a new driver. */
    private function studentLeftBehind(Student $student, ?int $oldBranchId): array
    {
        $notes = [];
        $places = $oldBranchId && SecondaryClass::ready() ? $student->secondaryEnrolments()->allBranches()
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>', today()))->get()
            ->map(fn ($e) => SecondaryClass::ofBranch($oldBranchId)->find($e->secondary_class_id))->filter() : collect();
        if ($places->isNotEmpty()) {
            $notes[] = __(':name is still in a secondary class of the old branch (:list). Take them out there and add them to one of the new branch.',
                ['name' => $student->name, 'list' => $places->map(fn ($c) => $c->label())->implode(', ')]);
        }
        if (TransportAssignment::allBranches()->where('student_id', $student->id)->whereNull('week_start')->whereNull('driver_id')->whereNull('teacher_id')->exists()) {
            $notes[] = __(':name needs a driver of the new branch: choose one in Transport.', ['name' => $student->name]);
        }

        return $notes;
    }

    // ------------------------------------------------------------ performance (admin + superadmin)

    public function performance(Request $request)
    {
        $user = $request->user();
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m'],
            'to' => ['nullable', 'date_format:Y-m', 'after_or_equal:from'],
            'branch' => ['nullable', 'integer'],
        ]);

        $from = $request->input('from', now()->format('Y').'-01');
        $to = $request->input('to', now()->format('Y-m'));
        $fromYm = (int) str_replace('-', '', $from);
        $toYm = (int) str_replace('-', '', $to);

        // The superadmin may look at any branch or all of them; an admin at the one picked in the top bar.
        $allBranches = Branch::orderBy('name')->get();
        if ($user->isSuperadmin()) {
            $branchId = $request->has('branch') ? ($request->integer('branch') ?: null) : BranchContext::selectedId();
            $branches = $allBranches;
        } else {
            $branchId = BranchContext::filterId();
            $branches = $allBranches->where('id', $branchId);
        }
        $chosen = $branchId ? $branches->where('id', $branchId) : $branches;

        $all = new BranchPerformance($branches->pluck('id')->all(), $fromYm, $toYm);
        $selected = $branchId ? new BranchPerformance([$branchId], $fromYm, $toYm) : $all;
        $heads = $all->headCounts();

        return view('branch.performance', [
            'from' => $from,
            'to' => $to,
            'branches' => $branches,
            'branchId' => $branchId,
            'branchName' => $branchId ? $branches->firstWhere('id', $branchId)?->name : __('All branches'),
            'canChoose' => $user->isSuperadmin(),
            'perBranch' => $all->byBranch(),
            'overall' => $all->total(),
            'summary' => $selected->total(),
            'months' => $selected->byMonth(),
            'heads' => $heads,
            'services' => $all->serviceCounts(),
            'chosen' => $chosen,
            'chosenHeads' => [
                'students' => $chosen->sum(fn ($b) => $heads[$b->id]['students'] ?? 0),
                'teachers' => $chosen->sum(fn ($b) => $heads[$b->id]['teachers'] ?? 0),
            ],
        ]);
    }

    private function validated(Request $request, ?Branch $branch = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('branches')->ignore($branch)->whereNull('deleted_at')],
            'code' => ['nullable', 'string', 'max:20'],
            'display_name' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:50'],
        ]);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
