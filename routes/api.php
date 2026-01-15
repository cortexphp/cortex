<?php

use Illuminate\Support\Facades\Route;
use Cortex\Http\Controllers\AGUIController;
use Cortex\Http\Controllers\AgentsController;

Route::prefix('api')->name('cortex.api.')->group(function () {
    Route::prefix('agents')->name('agents.')->group(function () {
        Route::match(['get', 'post'], '/{agent:string}/invoke', [AgentsController::class, 'invoke'])->name('invoke');
        Route::match(['get', 'post'], '/{agent:string}/stream', [AgentsController::class, 'stream'])->name('stream');
    });

    Route::post('/agui', AGUIController::class)->name('agui.invoke');
});
