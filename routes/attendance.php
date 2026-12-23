<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

Route::prefix('/attendance')->as('attendance.')->middleware('auth')->group(function () {
    // Admins see every class; a teacher sees only their own.
    Route::get('/', 'AttendanceController@index')->name('index');
    // A teacher marks their own classes; an admin may mark any class in the branch.
    Route::get('/{type}/{id}/{date}', 'AttendanceController@take')->name('take')
        ->whereIn('type', ['one-to-one', 'secondary'])->whereNumber('id')->where('date', '\d{4}-\d{2}-\d{2}');
    Route::post('/{type}/{id}/{date}', 'AttendanceController@save')->name('save')
        ->whereIn('type', ['one-to-one', 'secondary'])->whereNumber('id')->where('date', '\d{4}-\d{2}-\d{2}');
});
