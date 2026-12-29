<?php

use EyeBeam\Http\MapController;
use EyeBeam\Http\PageFileController;
use Illuminate\Support\Facades\Route;

Route::middleware('web')
    ->prefix(config('eyebeam.page_address'))
    ->name('eyebeam.')
    ->group(function (): void {
        Route::get('/', [MapController::class, 'showPage'])->name('page');
        Route::get('/scan', [MapController::class, 'scanProject'])->name('scan');
        Route::get('/layout', [MapController::class, 'readLayout'])->name('layout.read');
        Route::put('/layout', [MapController::class, 'saveLayout'])->name('layout.save');
        Route::get('/files/{fileName}', PageFileController::class)->name('file');
    });
