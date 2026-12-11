<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// Activity log: superadmin only.
Route::get('/activity-log', 'ActivityLogController@index')->middleware(['auth', 'superadmin'])->name('activity_log.index');
