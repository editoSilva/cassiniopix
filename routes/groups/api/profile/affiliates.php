<?php

use App\Http\Controllers\Api\Profile\AffiliateController;
use Illuminate\Support\Facades\Route;

Route::prefix('affiliates')
    ->group(function ()
    {
        Route::get('/', [AffiliateController::class, 'index']);
        Route::get('/referrals', [AffiliateController::class, 'referrals']);
        Route::get('/referrals/{id}/deposits', [AffiliateController::class, 'referralDeposits'])->whereNumber('id');
        Route::get('/generate', [AffiliateController::class, 'generateCode']);
        Route::post('/request', [AffiliateController::class, 'makeRequest'])->middleware('throttle:money');
    });
