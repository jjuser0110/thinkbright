<?php

use Illuminate\Support\Facades\Route;

Route::prefix('/regular-expenses')->as('recurring_expense.')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/', 'RecurringExpenseController@index')->name('index');
    Route::get('/create', 'RecurringExpenseController@create')->name('create');
    Route::post('/store', 'RecurringExpenseController@store')->name('store');
    Route::get('/edit/{recurringExpense}', 'RecurringExpenseController@edit')->name('edit');
    Route::post('/update/{recurringExpense}', 'RecurringExpenseController@update')->name('update');
    Route::post('/destroy/{recurringExpense}', 'RecurringExpenseController@destroy')->name('destroy');
    // This month's checklist on the Expenses page.
    Route::post('/pay/{recurringExpense}', 'RecurringExpenseController@pay')->name('pay');
    Route::post('/skip/{recurringExpense}', 'RecurringExpenseController@skip')->name('skip');
    Route::post('/unskip/{recurringExpense}', 'RecurringExpenseController@unskip')->name('unskip');
});
