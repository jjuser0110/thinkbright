<?php

namespace App\Http\Controllers;
use Illuminate\Support\Facades\Route;

Route::prefix('/student')->as('student.')->middleware(['auth', 'admin'])->group(function() {
    Route::get('/index', 'StudentController@index')->name('index');
    Route::post('/service/{student}', 'StudentController@toggleService')->name('service');
    Route::get('/create', 'StudentController@create')->name('create');
    Route::post('/store', 'StudentController@store')->name('store');
    Route::get('/show/{student}', 'StudentController@show')->name('show');
    Route::get('/timetable/{student}', 'StudentController@timetable')->name('timetable');
    Route::get('/edit/{student}', 'StudentController@edit')->name('edit');
    Route::post('/update/{student}', 'StudentController@update')->name('update');
    // No delete: students are only set to Inactive (their bills and attendance must stay).
});
