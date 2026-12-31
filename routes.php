<?php

use Forumwright\Projects\Pages\CodeController;
use Forumwright\Projects\Pages\FilesController;
use Illuminate\Support\Facades\Route;

$handle = '[A-Za-z0-9_]{1,30}';

Route::get('/@{handle}/code', [CodeController::class, 'show'])->where('handle', $handle)->name('projects.of');
Route::get('/code', [CodeController::class, 'all'])->name('projects.all');
Route::get('/code/{word}', [CodeController::class, 'address'])->where('word', '[0-9a-zA-Z]{8}')->middleware('throttle:60,1,forumwright-projects-address')->name('projects.address');
Route::get('/projects/files/{what}/{mark}', FilesController::class)->whereIn('what', ['look', 'script'])->where('mark', '[0-9a-f]+')
    ->withoutMiddleware('web') // the same for everybody: no session, no cookie
    ->name('projects.file');
Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('/settings/code', 'projects::own')->name('projects.own');
    Route::post('/settings/code/not-for-me', [CodeController::class, 'noThanks'])->middleware('throttle:20,1,forumwright-projects-no')->name('projects.no');
    Route::post('/settings/code/again', [CodeController::class, 'again'])->middleware('throttle:20,1,forumwright-projects-again')->name('projects.again');
    Route::post('/settings/code/disconnect', [CodeController::class, 'disconnect'])->middleware('throttle:20,1,forumwright-projects-disconnect')->name('projects.disconnect');
});
