<?php

use App\Http\Controllers\MulchController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', fn () => redirect()->route('mulch.index'));

Route::prefix('mulch')->name('mulch.')->group(function () {
    Route::get('/', [MulchController::class, 'index'])->name('index');
    Route::post('/run', [MulchController::class, 'run'])->name('run');
    Route::get('/article', [MulchController::class, 'article'])->name('article');
    Route::get('/runs/{id}', [MulchController::class, 'show'])->name('show');
    Route::get('/runs/{id}/export', [MulchController::class, 'export'])->name('export');
    Route::delete('/runs/{id}', [MulchController::class, 'destroy'])->name('destroy');
});
