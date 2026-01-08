<?php

use Fruitcake\Cors\CorsService;
use Illuminate\Support\Facades\Route;
use Cortex\Http\Controllers\AGUIController;
use Cortex\Http\Controllers\AgentsController;

config(['cors.paths' => ['/cortex/*']]);
config(['cors.allowed_origins' => ['*']]);
config(['cors.allowed_methods' => ['*']]);
config(['cors.allowed_headers' => ['*']]);
config(['cors.exposed_headers' => ['*']]);
config(['cors.supports_credentials' => true]);

Route::prefix('cortex')->name('cortex.')->group(function () {
    Route::prefix('agents')->name('agents.')->group(function () {
        Route::any('/{agent}/invoke', [AgentsController::class, 'invoke'])->name('invoke');
        Route::any('/{agent}/stream', [AgentsController::class, 'stream'])->name('stream');
    });

    Route::post('/agui', AGUIController::class)->name('agui.invoke');
});
