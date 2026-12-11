<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;

// Teacher: monthly comments on their 1-to-1 students (parents see them).
Route::middleware('auth')->group(function () {
    Route::get('/student-comments', 'StudentCommentController@index')->name('student_comment.index');
    Route::post('/student-comments', 'StudentCommentController@store')->name('student_comment.store');
    Route::post('/student-notes', 'StudentCommentController@storeNote')->name('student_comment.note');
    Route::delete('/student-notes/{note}', 'StudentCommentController@destroyNote')->whereNumber('note')->name('student_comment.note_destroy');
});
