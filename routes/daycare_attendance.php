<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// Teachers and admins mark daycare attendance for their branch; the month view is for admins.
Route::prefix('/daycare/attendance')->as('daycare_attendance.')->middleware('auth')->group(function () {
    Route::get('/', 'DaycareAttendanceController@index')->name('index');
    Route::get('/month', 'DaycareAttendanceController@month')->middleware('admin')->name('month');
    Route::post('/{date}', 'DaycareAttendanceController@save')->where('date', '\d{4}-\d{2}-\d{2}')->name('save');
});
