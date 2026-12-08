<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\TimetablePublication;
use App\Support\BranchContext;
use App\Support\WeekTimetable;
use Illuminate\Http\Request;

/**
 * Admin: look at any week's 1-to-1 timetable (default next week), change classes, then Publish.
 * Teachers and parents only see a week once it is published (Draft → Published → Updated).
 */
class TimetablePublishController extends Controller
{
    public function index(Request $request)
    {
        $monday = WeekTimetable::monday($request->query('week') ?: now()->addWeek()->toDateString());
        $weeks = [];
        foreach ($this->branchIds() as $branchId) {
            $rows = WeekTimetable::rows($monday, $branchId);
            $pub = TimetablePublication::where('branch_id', $branchId)->whereDate('week_start', $monday->toDateString())->first();
            $weeks[] = [
                'branch' => Branch::find($branchId),
                'rows' => $rows,
                'publication' => $pub,
                'changed' => $pub && $pub->sessions !== $rows->all(),
            ];
        }

        return view('timetable_publish.index', ['monday' => $monday, 'weeks' => $weeks]);
    }

    public function publish(Request $request)
    {
        $monday = WeekTimetable::monday($request->validate(['week' => ['required', 'date']])['week']);
        foreach ($this->branchIds() as $branchId) {
            $pub = TimetablePublication::firstOrNew(['branch_id' => $branchId, 'week_start' => $monday->toDateString()]);
            $pub->fill([
                'version' => $pub->exists ? $pub->version + 1 : 1,
                'sessions' => WeekTimetable::rows($monday, $branchId)->all(),
                'published_by' => $request->user()->id,
                'published_at' => now(),
            ])->save();
        }

        return redirect()->route('timetable_publish.index', ['week' => $monday->toDateString()])
            ->with('success', __('Timetable for the week of :date published. Teachers and parents can see it now.', ['date' => $monday->format('d M Y')]));
    }

    /** The branch being viewed, or every branch for the superadmin viewing all. */
    private function branchIds(): array
    {
        return ($id = BranchContext::filterId()) ? [$id] : Branch::orderBy('id')->pluck('id')->all();
    }
}
