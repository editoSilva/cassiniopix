<?php

use App\Http\Controllers\Gateway\DigitoPayController;
use Illuminate\Support\Facades\Route;

Route::post('digitopay/callback', [DigitoPayController::class, 'callback'])->name('digitopay.callback');
