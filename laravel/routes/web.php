<?php

use App\Http\Controllers\PublicController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicController::class, 'overview'])->name('overview');
Route::get('/get-started', [PublicController::class, 'getStarted'])->name('get-started');
Route::get('/projects', [PublicController::class, 'directory'])->name('directory');
Route::get('/aggregations', [PublicController::class, 'aggregations'])->name('aggregations');
Route::get('/compare', [PublicController::class, 'compare'])->name('compare');
Route::get('/projects/{id}', [PublicController::class, 'project'])->whereNumber('id')->name('project');
Route::get('/accounts/{id}', [PublicController::class, 'account'])->whereNumber('id')->name('account');
