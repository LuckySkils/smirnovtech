<?php

use App\Http\Controllers\FlowController;
use Illuminate\Support\Facades\Route;

Route::get('/', [FlowController::class, 'show'])->name('flow');
