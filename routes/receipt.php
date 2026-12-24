<?php

namespace App\Http\Controllers;
use Illuminate\Support\Facades\Route;

Route::prefix('/receipt')->as('receipt.')->middleware(['auth', 'admin'])->group(function() {
    Route::get('/index', 'ReceiptController@index')->name('index');
    Route::post('/pdfDetails', 'ReceiptController@pdfDetails')->name('pdfDetails');
});
