<?php

use App\Http\Controllers\IpadInstanceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ResponseController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', fn () => view('dashboard'))
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::get('/kiosk', fn () => view('kiosk.pair'))->name('kiosk.pair');
Route::post('/kiosk/pair', [ResponseController::class, 'pair'])->name('kiosk.pair.store');
Route::get('/kiosk/survey', [ResponseController::class, 'survey'])->name('kiosk.survey');
Route::post('/kiosk/response', [ResponseController::class, 'store'])->name('kiosk.response.store');

Route::middleware('auth')->group(function () {
    Route::get('/ipad-instances/create', [IpadInstanceController::class, 'create'])->name('ipad-instances.create');
    Route::resource('ipad-instances', IpadInstanceController::class)
        ->except(['create', 'edit', 'update'])
        ->names('ipad-instances');
    Route::get('/ipad-instances/{ipadInstance}/edit', [IpadInstanceController::class, 'edit'])->name('ipad-instances.edit');
    Route::put('/ipad-instances/{ipadInstance}', [IpadInstanceController::class, 'update'])->name('ipad-instances.update');
    Route::get('/responses', [ResponseController::class, 'index'])->name('responses.index');
    Route::get('/responses/export', [ResponseController::class, 'export'])->name('responses.export');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
