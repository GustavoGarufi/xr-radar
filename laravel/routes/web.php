<?php

use App\Http\Controllers\PublicController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicController::class, 'overview'])->name('overview');
Route::get('/get-started', [PublicController::class, 'getStarted'])->name('get-started');
Route::get('/projects', [PublicController::class, 'directory'])->name('directory');
Route::get('/contribute', [PublicController::class, 'contribute'])->name('contribute');
Route::post('/contribute/resolve', [PublicController::class, 'contributeResolve'])->name('contribute.resolve');
Route::get('/accounts', [PublicController::class, 'accounts'])->name('accounts');
Route::get('/emerging', [PublicController::class, 'emerging'])->name('emerging');
Route::get('/aggregations', [PublicController::class, 'aggregations'])->name('aggregations');
Route::get('/compare', [PublicController::class, 'compare'])->name('compare');
Route::get('/compare/search', [PublicController::class, 'compareSearch'])->name('compare.search');
Route::get('/compare/facts', [PublicController::class, 'compareFacts'])->name('compare.facts');
Route::get('/compare/table', [PublicController::class, 'compareTable'])->name('compare.table');
Route::get('/library', [PublicController::class, 'library'])->name('library');
Route::post('/library/resolve', [PublicController::class, 'libraryResolve'])->name('library.resolve');
Route::get('/feed', [PublicController::class, 'feed'])->name('feed');
Route::post('/feed/events', [PublicController::class, 'feedEvents'])->name('feed.events');
Route::get('/projects/{id}', [PublicController::class, 'project'])->whereNumber('id')->name('project');
Route::get('/projects/{id}/readme', [PublicController::class, 'projectReadme'])->whereNumber('id')->name('project.readme');
Route::get('/accounts/{id}', [PublicController::class, 'account'])->whereNumber('id')->name('account');
Route::get('/accounts/{id}/network', [PublicController::class, 'accountNetwork'])->whereNumber('id')->name('account.network');
