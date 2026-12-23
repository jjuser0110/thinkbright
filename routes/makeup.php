<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// Missed 1-to-1 lessons (teacher leave, student absent) and their make-up / cover teacher.
// The make-up / cover teacher (or an admin) marks whether the student came.
Route::post('/make-up/{makeup}/attend', 'MakeupLessonController@attend')->middleware('auth')->whereNumber('makeup')->name('makeup.attend');

Route::prefix('/make-up')->as('makeup.')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/', 'MakeupLessonController@index')->name('index');
    Route::get('/{makeup}/edit', 'MakeupLessonController@edit')->name('edit');
    Route::put('/{makeup}', 'MakeupLessonController@update')->name('update');
    Route::post('/{makeup}/done', 'MakeupLessonController@done')->name('done');
    // Missed secondary (group) lessons.
    Route::get('/secondary/{secondaryMakeup}/edit', 'SecondaryMakeupController@edit')->whereNumber('secondaryMakeup')->name('secondary.edit');
    Route::put('/secondary/{secondaryMakeup}', 'SecondaryMakeupController@update')->whereNumber('secondaryMakeup')->name('secondary.update');
});
