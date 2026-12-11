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
            'lunchMealPrice' => Setting::lunchMealPrice(),
            'daysPerMonth' => Setting::daysPerMonth(),
            'oneToOneLessons' => Setting::oneToOneLessons(),
            'oneToOneFee' => Setting::oneToOneFee(),
            'billByAttendance' => Setting::billByAttendance(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'daycare_fee' => ['required', 'numeric', 'min:0'],
            'bath_lunch_fee' => ['required', 'numeric', 'min:0'],
            'lunch_meal_price' => ['nullable', 'numeric', 'min:0'],
            'days_per_month' => ['required', 'integer', 'min:1', 'max:31'],
            'one_to_one_lessons' => ['required', 'integer', 'min:1', 'max:10'],
            'one_to_one_fee' => ['nullable', 'numeric', 'min:0'],
            'handling_commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        if (($data['lunch_meal_price'] ?? null) === null) {
            unset($data['lunch_meal_price']);
        }
        if (($data['one_to_one_fee'] ?? null) === null) {
            unset($data['one_to_one_fee']);
        }
        if (($data['handling_commission_percent'] ?? null) === null) {
            unset($data['handling_commission_percent']);
        }
        $data['bill_by_attendance'] = $request->boolean('bill_by_attendance') ? 1 : 0;

        foreach ($data as $key => $value) {
            Setting::set($key, $value);
        }

        // Unpaid bills of this month follow the new prices.
        foreach (\App\Models\AccountMonth::all() as $month) {
            \App\Support\BillRefresh::month($month);
        }

        return redirect()->route('fee_setting.edit')->with('success', __('Fee settings saved.'));
    }
}
