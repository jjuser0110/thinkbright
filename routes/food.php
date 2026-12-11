<?php

use Illuminate\Support\Facades\Route;

// Food is now part of Lunch; old links to the Food page land on Lunch.
Route::middleware(['auth', 'admin'])->get('/food/index', fn () => redirect()->route('lunch.index'))->name('food.index');
