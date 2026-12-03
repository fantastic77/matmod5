<?php

use App\Http\Controllers\CoupledController;
use App\Http\Controllers\CoupledIntegralController;
use App\Http\Controllers\CoupledMulchController;
use App\Http\Controllers\HeatController;
use App\Http\Controllers\HeatMulchController;
use App\Http\Controllers\MulchController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::view('/', 'tasks.index')->name('tasks');

Route::get('/heat', [HeatController::class, 'index'])->name('heat.index');
Route::get('/heat/mulch', [HeatMulchController::class, 'index'])->name('heat.mulch');
Route::get('/coupled', [CoupledController::class, 'index'])->name('coupled.index');
Route::get('/coupled/mulch', [CoupledMulchController::class, 'index'])->name('coupled.mulch');
Route::get('/coupled/integral', [CoupledIntegralController::class, 'index'])->name('coupled.integral');

Route::prefix('mulch')->name('mulch.')->group(function () {
    Route::get('/', [MulchController::class, 'index'])->name('index');
    Route::post('/run', [MulchController::class, 'run'])->name('run');
    Route::get('/article', [MulchController::class, 'article'])->name('article');
    Route::get('/runs/{id}', [MulchController::class, 'show'])->name('show');
    Route::get('/runs/{id}/export', [MulchController::class, 'export'])->name('export');
    Route::delete('/runs/{id}', [MulchController::class, 'destroy'])->name('destroy');
});
