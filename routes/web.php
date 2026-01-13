<?php

use Inertia\Inertia;
use Illuminate\Support\Facades\Route;

Route::get('/cortex', function () {
    return Inertia::render('dashboard')->rootView('cortex::app');
})->name('cortex.dashboard');
