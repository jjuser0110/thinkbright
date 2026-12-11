<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// Transport: drivers (no login), pickup assignments and the daily list. Admins only.
Route::prefix('/transport')->as('transport.')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/', 'TransportController@daily')->name('daily');
    Route::get('/by-driver', 'TransportController@byDriver')->name('driver');
    Route::post('/adjust/{assignment}', 'TransportController@adjust')->name('adjust');
    Route::post('/adjust-trip', 'TransportController@adjustTrip')->name('adjust_trip');
    Route::get('/assignments', 'TransportController@index')->name('index');
    Route::get('/assignments/create', 'TransportController@create')->name('create');
    Route::post('/assignments', 'TransportController@store')->name('store');
    Route::get('/assignments/{assignment}/edit', 'TransportController@edit')->name('edit');
    Route::put('/assignments/{assignment}', 'TransportController@update')->name('update');
    Route::delete('/assignments/{assignment}', 'TransportController@destroy')->name('destroy');
    Route::post('/drivers', 'TransportController@storeDriver')->name('driver.store');
    Route::put('/drivers/{driver}', 'TransportController@updateDriver')->name('driver.update');
    Route::delete('/drivers/{driver}', 'TransportController@destroyDriver')->name('driver.destroy');
});
