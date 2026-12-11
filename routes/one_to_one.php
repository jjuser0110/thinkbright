<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

Route::get('/my-classes', 'MyClassController@index')->middleware('auth')->name('my_classes.index');

// Weekly 1-to-1 timetable: admins see all teachers, a teacher sees their own classes.
Route::get('/one-to-one/timetable', 'OneToOneTimetableController@index')->middleware('auth')->name('one_to_one_timetable');

Route::prefix('/one-to-one')->as('one_to_one.')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/', 'OneToOneClassController@index')->name('index');
    Route::get('/create', 'OneToOneClassController@create')->name('create');
    Route::get('/busy', 'OneToOneClassController@busy')->name('busy');
    Route::post('/', 'OneToOneClassController@store')->name('store');
    Route::get('/{one_to_one}/edit', 'OneToOneClassController@edit')->name('edit');
    Route::put('/{one_to_one}', 'OneToOneClassController@update')->name('update');
    Route::delete('/{one_to_one}', 'OneToOneClassController@destroy')->name('destroy');
});
