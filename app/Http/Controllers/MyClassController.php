<?php

namespace App\Http\Controllers;

use App\Models\OneToOneClass;
use Illuminate\Http\Request;

class MyClassController extends Controller
{
    /** Teacher: every class I teach (1-to-1 and secondary) and my commission. Today's lessons and attendance are on Today. */
    public function index(Request $request)
    {
        $user = $request->user();
        $classes = $user->oneToOneClasses()->with('student.school')->currentlyActive()
            ->orderBy('day')->orderBy('start_time')->get();

        return view('my_classes.index', [
            'classes' => $classes,
            'commission' => ($detail = \App\Support\Commission::forTeacher($user, now()->year, now()->month))['total'],
            'commissionDetail' => $detail,
            'month' => $month = UserController::month($request),
            'handled' => \App\Support\Commission::handlingSummary($user, $month->year, $month->month),
            'secondary' => \App\Models\SecondaryClass::ready() ? \App\Models\SecondaryClass::running()->where('teacher_id', $user->id)
                ->orderBy('day')->orderBy('start_time')->get()->each(fn ($c) => $c->students = $c->studentsOn(today()->max($c->start_date))) : collect(),
        ]);
    }
}
