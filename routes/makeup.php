<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// Missed 1-to-1 lessons (teacher leave, student absent) and their make-up / cover teacher.
Route::prefix('/make-up')->as('makeup.')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/', 'MakeupLessonController@index')->name('index');
    Route::get('/{makeup}/edit', 'MakeupLessonController@edit')->name('edit');
    Route::put('/{makeup}', 'MakeupLessonController@update')->name('update');
    Route::post('/{makeup}/done', 'MakeupLessonController@done')->name('done');
});
