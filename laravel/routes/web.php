<?php

use App\Http\Controllers\PublicController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicController::class, 'overview'])->name('overview');
Route::get('/projects', [PublicController::class, 'directory'])->name('directory');
Route::get('/projects/{id}', [PublicController::class, 'project'])->whereNumber('id')->name('project');
