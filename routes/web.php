<?php

use App\Http\Controllers\FlowController;
use Illuminate\Support\Facades\Route;

Route::get('/', [FlowController::class, 'show'])->name('flow');

// Разбор и ответ ходят в LLM: 20 запросов в минуту на IP (SPEC §4.3).
Route::middleware('throttle:20,1')->group(function () {
    Route::post('/operations/{id}/classify', [FlowController::class, 'classify'])->name('operations.classify');
    Route::post('/operations/{id}/answer', [FlowController::class, 'answer'])->name('operations.answer');
    // Чат операций (SPEC §5.3a): разбор и выбор слота ходят в LLM.
    Route::post('/operations/message', [FlowController::class, 'message'])->name('operations.message');
    Route::post('/operations/example', [FlowController::class, 'example'])->name('operations.example');
});

Route::post('/operations/{id}/clear', [FlowController::class, 'clear'])->name('operations.clear');
Route::post('/operations/{id}/confirm', [FlowController::class, 'confirm'])->name('operations.confirm');
Route::post('/operations/{id}/override', [FlowController::class, 'override'])->name('operations.override');
Route::post('/view', [FlowController::class, 'view'])->name('view');
Route::post('/scenario', [FlowController::class, 'scenario'])->name('scenario');
Route::post('/reset', [FlowController::class, 'reset'])->name('reset');
