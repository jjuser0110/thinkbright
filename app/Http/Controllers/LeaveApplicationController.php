<?php

namespace App\Http\Controllers;

use App\Models\LeaveApplication;
use App\Models\MakeupLesson;
use App\Models\SecondaryMakeup;
use App\Notifications\LeaveDecided;
use Illuminate\Http\Request;

class LeaveApplicationController extends Controller
{
    /** Admin: all leave applications, filtered by status. */
    public function index(Request $request)
    {
        $status = $request->input('status', 'pending');

        $applications = LeaveApplication::with(['user', 'approver'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest()
            ->get();

        return view('leave.index', [
            'applications' => $applications,
            'status' => $status,
            'counts' => LeaveApplication::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function approve(Request $request, LeaveApplication $leave)
    {
        return $this->decide($request, $leave, 'approved');
    }

    public function reject(Request $request, LeaveApplication $leave)
    {
        return $this->decide($request, $leave, 'rejected');
    }

    /** Approved but not taken after all: the days go back. Make-ups already arranged stay, and the admin is told. */
    public function cancel(Request $request, LeaveApplication $leave)
    {
        $data = $request->validate(['admin_remarks' => ['nullable', 'string', 'max:255']]);
        if ($leave->status !== 'approved') {
            return back()->with('error', __('Only an approved leave can be cancelled here.'));
        }
        $leave->update(['status' => 'cancelled', 'approved_by' => $request->user()->id, 'approved_at' => now(),
            'admin_remarks' => $data['admin_remarks'] ?? $leave->admin_remarks]);
        $leave->user->notify(new LeaveDecided($leave));

        // Lessons still waiting leave the make-up list; those already arranged are for the admin to undo.
        MakeupLesson::sync();
        SecondaryMakeup::sync();
        $arranged = MakeupLesson::where('leave_application_id', $leave->id)->where('status', '!=', 'waiting')->count()
            + (SecondaryMakeup::ready() ? SecondaryMakeup::where('leave_application_id', $leave->id)->where('status', '!=', 'waiting')->count() : 0);

        return back()->with('success', __('Leave cancelled for :name.', ['name' => $leave->user->name]))
            ->with('warning', $arranged ? __(':n lesson(s) of this leave were already arranged. Check them in Make-up classes.', ['n' => $arranged]) : null);
    }

    private function decide(Request $request, LeaveApplication $leave, string $status)
    {
        $data = $request->validate(['admin_remarks' => ['nullable', 'string', 'max:255']]);

        if ($leave->status !== 'pending') {
            return back()->with('error', __('This application has already been processed.'));
        }

        $leave->update([
            'status' => $status,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'admin_remarks' => $data['admin_remarks'] ?? null,
        ]);

        $leave->user->notify(new LeaveDecided($leave));
        // Lessons this teacher was going to cover or make up on those days need somebody else.
        $again = $status === 'approved' ? $leave->releaseMakeups() : 0;

        return back()->with('warning', $again ? __(':n make-up or cover lesson(s) of this teacher are back in To arrange. Pick another teacher or day in Make-up classes.', ['n' => $again]) : null)
            ->with('success', $status === 'approved'
            ? __('Leave approved for :name.', ['name' => $leave->user->name])
            : __('Leave rejected for :name.', ['name' => $leave->user->name]));
    }
}
