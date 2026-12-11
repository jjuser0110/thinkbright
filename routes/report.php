<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// Reports (all financial information): admins see their branch, the superadmin all branches.
Route::get('/reports', 'ReportController@index')->middleware(['auth', 'admin'])->name('report.index');
