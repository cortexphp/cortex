<?php

use Inertia\Inertia;
use Cortex\Facades\AgentRegistry;
use Illuminate\Support\Facades\Route;

Route::prefix('cortex')->name('cortex.')->group(function () {
    Route::get('/', function () {
        return Inertia::render('dashboard')->rootView('cortex::app');
    })->name('dashboard');

    Route::prefix('agents')->name('agents.')->group(function () {
        Route::get('/', function () {
            return Inertia::render('agents/index', [
                'agents' => AgentRegistry::toArray(),
            ])
                ->rootView('cortex::app');
        })->name('index');

        Route::get('/{agent:string}', function ($agent) {
            $agent = AgentRegistry::get($agent);
            return Inertia::render('agents/show', [
                'agent' => [
                    'id' => $agent->getId(),
                    'name' => $agent->getName(),
                    'description' => $agent->getDescription(),
                ],
            ])->rootView('cortex::app');
        })->name('show');
    });
});
