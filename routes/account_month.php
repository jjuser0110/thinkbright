<?php

namespace App\Http\Controllers;
use Illuminate\Support\Facades\Route;

Route::prefix('/account_month')->as('account_month.')->middleware(['auth', 'admin'])->group(function() {
    Route::get('/index', 'AccountMonthController@index')->name('index');
    Route::get('/create', 'AccountMonthController@create')->name('create');
    Route::post('/store', 'AccountMonthController@store')->name('store');
    Route::get('/sync/{account_month}', 'AccountMonthController@sync')->name('sync');
    Route::post('/apply-fees/{account_month}', 'AccountMonthController@applyFees')->name('apply_fees');
    Route::get('/edit/{account_month}', 'AccountMonthController@edit')->name('edit');
    Route::get('/update/{table_name}/{table_value}', 'AccountMonthController@update')->name('update');
    Route::post('/cell/{account_month}', 'AccountMonthController@saveCell')->name('cell');
    Route::get('/destroy/{account_month}', 'AccountMonthController@destroy')->name('destroy');
    Route::get('/destroy_specific_acc/{account}', 'AccountMonthController@destroy_specific_acc')->name('destroy_specific_acc');
});

// Read-only monthly account (view and copy; edit at the source).
\Illuminate\Support\Facades\Route::get('/account_month/view/{account_month}', [\App\Http\Controllers\AccountMonthViewController::class, 'show'])
    ->middleware(['auth', 'admin'])->name('account_month.view');
