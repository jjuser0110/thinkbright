<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// Admin logins: superadmin only. Teachers are on the staff page (routes/user.php).
Route::prefix('/admins')->as('admin_account.')->middleware(['auth', 'superadmin'])->group(function () {
    Route::get('/', 'AdminAccountController@index')->name('index');
    Route::get('/create', 'AdminAccountController@create')->name('create');
    Route::post('/store', 'AdminAccountController@store')->name('store');
    Route::get('/edit/{id}', 'AdminAccountController@edit')->whereNumber('id')->name('edit');
    Route::post('/update/{id}', 'AdminAccountController@update')->whereNumber('id')->name('update');
});
