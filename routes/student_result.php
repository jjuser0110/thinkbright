<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// School results: admins and teachers (which students: StudentResult::studentsFor).
Route::prefix('/results')->as('student_result.')->middleware('auth')->group(function () {
    Route::get('/', 'StudentResultController@index')->name('index');
    Route::get('/{student}', 'StudentResultController@show')->name('show');
    Route::get('/{student}/add', 'StudentResultController@create')->name('create');
    Route::post('/{student}', 'StudentResultController@store')->name('store');
    Route::get('/{student}/{result}/edit', 'StudentResultController@edit')->whereNumber('result')->name('edit');
    Route::put('/{student}/{result}', 'StudentResultController@update')->whereNumber('result')->name('update');
    Route::delete('/{student}/{result}', 'StudentResultController@destroy')->whereNumber('result')->name('destroy');
});
