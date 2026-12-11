<?php

namespace App\Http\Controllers;
use Illuminate\Support\Facades\Route;

Route::prefix('/salary')->as('salary.')->middleware(['auth', 'superadmin'])->group(function() {
    Route::get('/index', 'SalaryController@index')->name('index');
    Route::get('/create', 'SalaryController@create')->name('create');
    Route::post('/store', 'SalaryController@store')->name('store');
    Route::get('/edit/{salary}', 'SalaryController@edit')->name('edit');
    Route::post('/update/{salary}', 'SalaryController@update')->name('update');
    Route::get('/destroy/{salary}', 'SalaryController@destroy')->name('destroy');
    Route::post('/month/{ym}/delete', 'SalaryController@destroyMonth')->where('ym', '\d{4}-\d{2}')->name('destroy_month');
    Route::post('/pdfDetails', 'SalaryController@pdfDetails')->name('pdfDetails');
    Route::get('/prefill', 'SalaryController@prefill')->name('prefill');
    Route::get('/run', 'SalaryController@run')->name('run');
    Route::post('/run', 'SalaryController@storeRun')->name('store_run');
    Route::post('/pay-selected', 'SalaryController@paySelected')->name('pay_selected');
    Route::post('/add/{user}', 'SalaryController@addOne')->name('add_one');
    Route::post('/cell/{salary}', 'SalaryController@cell')->name('cell');
    Route::get('/pay/{salary}', 'SalaryController@pay')->name('pay');
    Route::post('/pay/{salary}', 'SalaryController@markPaid')->name('mark_paid');
    Route::post('/unpay/{salary}', 'SalaryController@markUnpaid')->name('mark_unpaid');
});
