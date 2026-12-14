<?php

use App\Http\Controllers\CanvasController;
use App\Http\Controllers\GuessController;
use Illuminate\Support\Facades\Route;

Route::get('/meta', [CanvasController::class, 'meta']);
Route::get('/strokes', [CanvasController::class, 'index']);
Route::post('/strokes', [CanvasController::class, 'store']);
Route::delete('/strokes', [CanvasController::class, 'clear']);
Route::post('/cursors', [CanvasController::class, 'cursor']);
Route::post('/guesses', [GuessController::class, 'store']);
