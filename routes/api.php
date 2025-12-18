<?php

use Illuminate\Support\Facades\Route;
use Cortex\Http\Controllers\AgentsController;

Route::prefix('cortex')->name('cortex.')->group(function () {
    Route::prefix('agents')->name('agents.')->group(function () {
        Route::get('/{agent}/invoke', [AgentsController::class, 'invoke'])->name('invoke');
        Route::get('/{agent}/stream', [AgentsController::class, 'stream'])->name('stream');
    });
});
