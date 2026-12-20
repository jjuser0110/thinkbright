<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// Reports (all financial information): superadmin only.
Route::get('/reports', 'ReportController@index')->middleware(['auth', 'superadmin'])->name('report.index');
