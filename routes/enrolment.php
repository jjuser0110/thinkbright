<?php

use Illuminate\Support\Facades\Route;

// The enrolment list is now the Students page (tiles and service filter on top); old links land there.
Route::middleware(['auth', 'admin'])->get('/daycare/enrolments', fn () => redirect()->route('student.index', request()->only('service')))->name('enrolment.index');
