<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

Route::prefix('/my-salary')->as('my_salary.')->middleware('auth')->group(function () {
    Route::get('/', 'MySalaryController@index')->name('index');
    Route::get('/{salary}', 'MySalaryController@show')->name('show');
});
