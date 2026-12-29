<?php

use App\Http\Controllers\Api\V1Controller;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:60,1')->group(function () {
    Route::get('/overview', [V1Controller::class, 'overview']);
    Route::get('/projects', [V1Controller::class, 'projects']);
    Route::get('/projects/{id}', [V1Controller::class, 'project'])->whereNumber('id');
    Route::get('/projects/{id}/observations', [V1Controller::class, 'observations'])->whereNumber('id');
    Route::get('/projects/{id}/releases', [V1Controller::class, 'releases'])->whereNumber('id');
    Route::get('/projects/{id}/contributors', [V1Controller::class, 'contributors'])->whereNumber('id');
    Route::get('/projects/{id}/issues', [V1Controller::class, 'issues'])->whereNumber('id');
    Route::get('/projects/{id}/pulls', [V1Controller::class, 'pulls'])->whereNumber('id');
    Route::get('/projects/{id}/opportunities', [V1Controller::class, 'opportunities'])->whereNumber('id');
    Route::get('/projects/{id}/health', [V1Controller::class, 'health'])->whereNumber('id');
    Route::get('/projects/{id}/related', [V1Controller::class, 'related'])->whereNumber('id');
    Route::get('/projects/{id}/compatibility', [V1Controller::class, 'compatibility'])->whereNumber('id');
    Route::get('/accounts', [V1Controller::class, 'accounts']);
    Route::get('/accounts/{id}', [V1Controller::class, 'account'])->whereNumber('id');
    Route::get('/accounts/{id}/participation', [V1Controller::class, 'participation'])->whereNumber('id');
    Route::get('/accounts/{id}/repositories', [V1Controller::class, 'accountRepositories'])->whereNumber('id');
    Route::get('/compare', [V1Controller::class, 'compare']);
    Route::get('/trending', [V1Controller::class, 'trending']);
    Route::get('/categories', [V1Controller::class, 'categories']);
    Route::get('/aggregations', [V1Controller::class, 'aggregations']);
    Route::get('/aggregations/languages', [V1Controller::class, 'aggregationLanguages']);
    Route::get('/aggregations/categories', [V1Controller::class, 'aggregationCategories']);
    Route::get('/lookout', [V1Controller::class, 'lookout']);
    Route::get('/emerging', [V1Controller::class, 'emerging']);
    Route::get('/sources', [V1Controller::class, 'sources']);
});
