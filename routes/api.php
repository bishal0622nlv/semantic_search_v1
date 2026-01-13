<?php

use App\Http\Controllers\VacancyController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');


Route::controller(VacancyController::class)
    ->prefix('v1/vacancies')
    ->group(function () {
        Route::get('/', 'index');
        Route::post('/search', 'search');
        Route::post('/', 'store');
    });
