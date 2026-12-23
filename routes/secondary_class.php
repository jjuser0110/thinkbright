<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// Weekly timetable of secondary classes: admins see all, a teacher their own.
Route::get('/secondary/timetable', 'SecondaryTimetableController@index')->middleware('auth')->name('secondary.timetable');

Route::prefix('/secondary')->as('secondary.')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/', 'SecondaryClassController@index')->name('index');
    Route::get('/create', 'SecondaryClassController@create')->name('create');
    Route::post('/', 'SecondaryClassController@store')->name('store');
    Route::get('/{secondary}', 'SecondaryClassController@show')->whereNumber('secondary')->name('show');
    Route::get('/{secondary}/edit', 'SecondaryClassController@edit')->whereNumber('secondary')->name('edit');
    Route::put('/{secondary}', 'SecondaryClassController@update')->whereNumber('secondary')->name('update');
    Route::delete('/{secondary}', 'SecondaryClassController@destroy')->whereNumber('secondary')->name('destroy');
    Route::post('/{secondary}/students', 'SecondaryClassController@enrol')->whereNumber('secondary')->name('enrol');
    Route::post('/{secondary}/students/{enrolment}/leave', 'SecondaryClassController@leave')->whereNumber(['secondary', 'enrolment'])->name('leave');
});
