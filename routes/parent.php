<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// Admin: parent logins, from the student page.
Route::prefix('/student/{student}/parent-login')->as('parent_account.')->middleware(['auth', 'admin'])->group(function () {
    Route::post('/', 'ParentAccountController@store')->name('store');
    Route::post('/{parent}/password', 'ParentAccountController@resetPassword')->name('password')->whereNumber('parent');
    Route::delete('/{parent}', 'ParentAccountController@unlink')->name('unlink')->whereNumber('parent');
});

// Parent pages: their children's timetable, attendance, bills, and leave.
Route::prefix('/parent')->as('parent.')->middleware('auth')->group(function () {
    Route::get('/', 'ParentController@home')->name('home');
    Route::get('/{student}/timetable', 'ParentController@timetable')->whereNumber('student')->name('timetable');
    Route::post('/receipt/{account}', 'ParentController@receipt')->whereNumber('account')->name('receipt');
    Route::post('/{student}/leave', 'ParentController@storeLeave')->whereNumber('student')->name('leave.store');
    Route::delete('/leave/{leave}', 'ParentController@destroyLeave')->whereNumber('leave')->name('leave.destroy');
});
