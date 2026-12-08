<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Models\Setting;
use Illuminate\Http\Request;

class FeeSettingController extends Controller
{
    public function edit()
    {
        return view('fee_setting.edit', [
            'daycareFee' => Setting::daycareFee(),
            'bathLunchFee' => Setting::bathLunchFee(),
            'daysPerMonth' => Setting::daysPerMonth(),
            'oneToOneLessons' => Setting::oneToOneLessons(),
            'billByAttendance' => Setting::billByAttendance(),
            'handlingPercent' => \App\Support\Commission::handlingPercent(),
            'schools' => School::orderBy('name')->get(['id', 'name', 'transport_fee']),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'daycare_fee' => ['required', 'numeric', 'min:0'],
            'bath_lunch_fee' => ['required', 'numeric', 'min:0'],
            'days_per_month' => ['required', 'integer', 'min:1', 'max:31'],
            'one_to_one_lessons' => ['required', 'integer', 'min:1', 'max:10'],
            'handling_commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        if ($data['handling_commission_percent'] === null) {
            unset($data['handling_commission_percent']);
        }
        $data['bill_by_attendance'] = $request->boolean('bill_by_attendance') ? 1 : 0;

        foreach ($data as $key => $value) {
            Setting::set($key, $value);
        }

        return redirect()->route('fee_setting.edit')->with('success', __('Fee settings saved.'));
    }
}
