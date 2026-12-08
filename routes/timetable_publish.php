<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// Weekly 1-to-1 timetable publishing: admins only.
Route::prefix('/timetable/week')->as('timetable_publish.')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/', 'TimetablePublishController@index')->name('index');
    Route::post('/publish', 'TimetablePublishController@publish')->name('publish');
});
