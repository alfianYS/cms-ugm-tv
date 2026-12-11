<?php

use App\Http\Controllers\MediaController;
use Illuminate\Support\Facades\Route;

Route::get('/media/{asset}', MediaController::class)
    ->middleware('auth')
    ->name('media.show');

Route::get('/', function () {
    return view('welcome');
});
