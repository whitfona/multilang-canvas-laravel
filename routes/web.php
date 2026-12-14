<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->file(public_path('canvas/index.html')));

Route::get('/how-it-works', fn () => response()->file(public_path('canvas/how-it-works.html')));
