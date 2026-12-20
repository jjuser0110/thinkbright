<?php

namespace App\Http\Controllers;
use Illuminate\Support\Facades\Route;

Route::prefix('/user')->as('user.')->middleware(['auth', 'admin'])->group(function() {
    Route::get('/index', 'UserController@index')->name('index');
    Route::get('/create', 'UserController@create')->name('create');
    Route::post('/store', 'UserController@store')->name('store');
    Route::get('/show/{user}', 'UserController@show')->name('show');
    Route::get('/edit/{user}', 'UserController@edit')->name('edit');
    Route::post('/update/{user}', 'UserController@update')->name('update');
    // No delete: staff are only set to Inactive (their salaries, leave and classes must stay).
    Route::get('/handling/{user}', 'UserController@handling')->name('handling');
    Route::post('/handling-percent', 'UserController@handlingPercent')->middleware('superadmin')->name('handling_percent');

    
});
