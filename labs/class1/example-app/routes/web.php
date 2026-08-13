<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/hello', fn () => 'Hello, World!');

Route::get('/status', fn () => response()->json([
    'app' => config('app.name'),
    'env' => app()->environment(),
]));
