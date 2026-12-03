<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// Branch performance: the superadmin sees every branch, an admin sees their own.
Route::get('/branches/performance', 'BranchController@performance')->middleware(['auth', 'admin'])->name('branch.performance');

// Branch management: superadmin only.
Route::prefix('/branches')->as('branch.')->middleware(['auth', 'superadmin'])->group(function () {
    Route::get('/', 'BranchController@index')->name('index');
    Route::get('/create', 'BranchController@create')->name('create');
    Route::post('/store', 'BranchController@store')->name('store');
    Route::get('/view/{branch}', 'BranchController@show')->name('show');
    Route::get('/edit/{branch}', 'BranchController@edit')->name('edit');
    Route::post('/update/{branch}', 'BranchController@update')->name('update');
    Route::post('/destroy/{branch}', 'BranchController@destroy')->name('destroy');
    Route::post('/switch', 'BranchController@switch')->name('switch');
    Route::get('/transfer', 'BranchController@transfer')->name('transfer');
    Route::post('/transfer', 'BranchController@transferStore')->name('transfer.store');
});
