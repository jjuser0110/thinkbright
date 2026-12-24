<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// Teacher: my leave
Route::prefix('/my-leave')->as('my_leave.')->middleware('auth')->group(function () {
    Route::get('/', 'MyLeaveController@index')->name('index');
    Route::post('/', 'MyLeaveController@store')->name('store');
    Route::post('/{leave}/cancel', 'MyLeaveController@cancel')->name('cancel');
    Route::post('/{leave}/mc', 'MyLeaveController@uploadMc')->name('upload_mc');
    Route::get('/{leave}/mc', 'MyLeaveController@mc')->name('mc');
});

// Admin: approve / reject / cancel an approved one
Route::prefix('/leave')->as('leave.')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/', 'LeaveApplicationController@index')->name('index');
    Route::post('/{leave}/approve', 'LeaveApplicationController@approve')->name('approve');
    Route::post('/{leave}/reject', 'LeaveApplicationController@reject')->name('reject');
    Route::post('/{leave}/cancel', 'LeaveApplicationController@cancel')->name('cancel');
});
