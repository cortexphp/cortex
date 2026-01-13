<?php

use Inertia\Inertia;
use Illuminate\Support\Facades\Route;

Route::get('/cortex', function () {
    return Inertia::render('dashboard')->rootView('cortex::app');
})->name('cortex.dashboard');

Route::get('/cortex/playground', function () {
    return Inertia::render('playground')->rootView('cortex::app');
})->name('cortex.playground');
