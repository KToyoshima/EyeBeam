<?php

use EyeBeam\Http\DraftController;
use EyeBeam\Http\MapController;
use EyeBeam\Http\PageFileController;
use EyeBeam\Http\SimulationController;
use Illuminate\Support\Facades\Route;

Route::middleware('web')
    ->prefix(config('eyebeam.page_address'))
    ->name('eyebeam.')
    ->group(function (): void {
        Route::get('/', [MapController::class, 'showPage'])->name('page');
        Route::get('/scan', [MapController::class, 'scanProject'])->name('scan');
        Route::get('/layout', [MapController::class, 'readLayout'])->name('layout.read');
        Route::put('/layout', [MapController::class, 'saveLayout'])->name('layout.save');
        Route::get('/drafts', [DraftController::class, 'readDrafts'])->name('drafts.read');
        Route::put('/drafts', [DraftController::class, 'saveDrafts'])->name('drafts.save');
        Route::get('/scenarios', [SimulationController::class, 'readScenarios'])->name('scenarios.read');
        Route::put('/scenarios', [SimulationController::class, 'saveScenarios'])->name('scenarios.save');
        Route::post('/simulations', [SimulationController::class, 'runScenario'])->name('simulations.run');
        Route::get('/files/{fileName}', PageFileController::class)->name('file');
    });
