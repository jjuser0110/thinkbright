<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// Teacher: my payslips
Route::prefix('/my-salary')->as('my_salary.')->middleware('auth')->group(function () {
    Route::get('/', 'MySalaryController@index')->name('index');
    Route::post('/pdf', 'MySalaryController@pdfDetails')->name('pdf');
});
