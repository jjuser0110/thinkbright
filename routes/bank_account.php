<?php

namespace App\Http\Controllers;
use Illuminate\Support\Facades\Route;

// An admin keeps the accounts of the own branch; only the superadmin deletes.
Route::prefix('/bank-account')->as('bank_account.')->middleware(['auth', 'admin'])->group(function() {
    Route::get('/index', 'BankAccountController@index')->name('index');
    Route::get('/create', 'BankAccountController@create')->name('create');
    Route::post('/store', 'BankAccountController@store')->name('store');
    Route::get('/edit/{bankAccount}', 'BankAccountController@edit')->name('edit');
    Route::post('/update/{bankAccount}', 'BankAccountController@update')->name('update');
    Route::post('/destroy/{bankAccount}', 'BankAccountController@destroy')->middleware('superadmin')->name('destroy');

    Route::post('/recalculate/{bankAccount}', 'TransactionController@recalculate')->name('recalculate');
    Route::get('/transaction-list/{bankAccount}', 'TransactionController@index')->name('transaction');
    Route::prefix('/transaction')->as('transaction.')->group(function() {
        Route::post('/deposit', 'TransactionController@deposit')->name('deposit');
        Route::post('/withdraw', 'TransactionController@withdraw')->name('withdraw');
        Route::post('/update', 'TransactionController@update')->name('update');
        Route::post('/destroy/{transaction}', 'TransactionController@destroy')->middleware('superadmin')->name('destroy');
    });
});
