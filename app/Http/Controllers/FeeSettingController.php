<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\Request;

class FeeSettingController extends Controller
{
    public function edit()
    {
        $now = now();

        return view('fee_setting.edit', [
            'daycareFee' => Setting::daycareFee(),
            'bathLunchFee' => Setting::bathLunchFee(),
            'daycareDailyFee' => Setting::dailyFee('daycare'),
            'bathLunchDailyFee' => Setting::dailyFee('bath_lunch'),
            'extraFees' => ['tt_add' => Setting::extraFee('tt_add'), 'transport_add' => Setting::extraFee('transport_add')],
            'extraModes' => ['tt_add' => Setting::extraMode('tt_add'), 'transport_add' => Setting::extraMode('transport_add')],
            'lunchMealPrice' => Setting::lunchMealPrice(),
            'oneToOneLessons' => Setting::oneToOneLessons(),
            'oneToOneFee' => Setting::oneToOneFee(),
            'oneToOneCommission' => Setting::oneToOneCommission(),
            'billByAttendance' => Setting::billByAttendance(),
            'weekdays' => Setting::weekdaysIn($now->year, $now->month),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'daycare_fee' => ['required', 'numeric', 'min:0'],
            'bath_lunch_fee' => ['required', 'numeric', 'min:0'],
            'daycare_daily_fee' => ['nullable', 'numeric', 'min:0'],
            'bath_lunch_daily_fee' => ['nullable', 'numeric', 'min:0'],
            'tt_add_fee' => ['nullable', 'numeric', 'min:0'],
            'tt_add_mode' => ['required', 'in:day,month'],
            'transport_add_fee' => ['nullable', 'numeric', 'min:0'],
            'transport_add_mode' => ['required', 'in:day,month'],
            'one_to_one_lessons' => ['required', 'integer', 'min:1', 'max:10'],
            'one_to_one_fee' => ['nullable', 'numeric', 'min:0'],
            'one_to_one_commission' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'handling_commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lunch_meal_price' => ['nullable', 'numeric', 'min:0'],
        ]);
        // Empty per-day price = monthly fee ÷ Mon-Fri days (saved as empty). Other empty boxes keep their value.
        foreach (['daycare_daily_fee', 'bath_lunch_daily_fee'] as $key) {
            $data[$key] = $data[$key] ?? '';
        }
        $data = array_filter($data, fn ($v) => $v !== null);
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
