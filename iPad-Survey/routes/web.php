<?php

use App\Http\Controllers\IpadInstanceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ResponseController;
use App\Http\Controllers\WorkshopArchiveController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::post('/pair', [ResponseController::class, 'pair'])
    ->middleware('throttle:pairing')
    ->name('kiosk.pair.store');
Route::get('/survey', [ResponseController::class, 'survey'])
    ->middleware('kiosk.pairing')
    ->name('kiosk.survey');
Route::post('/survey/response', [ResponseController::class, 'store'])
    ->middleware('kiosk.pairing')
    ->name('kiosk.response.store');

Route::get('/bekijk-antwoorden', [ResponseController::class, 'publicForm'])->name('public.answers');
Route::post('/bekijk-antwoorden', [ResponseController::class, 'publicLookup'])
    ->middleware('throttle:public-results')
    ->name('public.answers.lookup');
Route::get('/bekijk-antwoorden/resultaten', [ResponseController::class, 'publicShow'])->name('public.answers.show');
Route::post('/bekijk-antwoorden/wissen', [ResponseController::class, 'publicClear'])->name('public.answers.clear');

Route::get('/dashboard', fn () => redirect()->route('ipad-instances.index'))
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/workshop-archive', [WorkshopArchiveController::class, 'index'])->name('workshop-archive.index');
    Route::post('/workshop-archive', [WorkshopArchiveController::class, 'archive'])->name('workshop-archive.archive');
    Route::post('/workshop-archive/restore', [WorkshopArchiveController::class, 'restore'])->name('workshop-archive.restore');
    Route::get('/ipad-instances/create', [IpadInstanceController::class, 'create'])->name('ipad-instances.create');
    Route::match(['post', 'patch'], '/ipad-instances/{ipadInstance}/active', [IpadInstanceController::class, 'toggle'])
        ->name('ipad-instances.toggle');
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
