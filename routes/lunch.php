<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// Daily lunch list and its expense: admins only.
Route::prefix('/lunch')->as('lunch.')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/', 'LunchController@index')->name('index');
    Route::get('/week', 'LunchController@week')->name('week');
    Route::post('/', 'LunchController@store')->name('store');
    Route::post('/auto', 'LunchController@auto')->name('auto');
});
