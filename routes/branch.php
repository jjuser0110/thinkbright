<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// Branch performance: superadmin only.
Route::get('/branches/performance', 'BranchController@performance')->middleware(['auth', 'superadmin'])->name('branch.performance');

// Top bar: the superadmin picks any branch, an admin one of their own.
Route::post('/branches/switch', 'BranchController@switch')->middleware(['auth', 'admin'])->name('branch.switch');

// Branch management: superadmin only.
Route::prefix('/branches')->as('branch.')->middleware(['auth', 'superadmin'])->group(function () {
    Route::get('/', 'BranchController@index')->name('index');
    Route::get('/create', 'BranchController@create')->name('create');
    Route::post('/store', 'BranchController@store')->name('store');
    Route::get('/view/{branch}', 'BranchController@show')->name('show');
    Route::get('/edit/{branch}', 'BranchController@edit')->name('edit');
    Route::post('/update/{branch}', 'BranchController@update')->name('update');
    Route::post('/destroy/{branch}', 'BranchController@destroy')->name('destroy');
    Route::get('/transfer', 'BranchController@transfer')->name('transfer');
    Route::post('/transfer', 'BranchController@transferStore')->name('transfer.store');
});
