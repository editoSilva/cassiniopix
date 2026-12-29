<?php

use App\Http\Controllers\MetaWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('webhooks/meta', [MetaWebhookController::class, 'verify'])->name('meta.webhook');
Route::post('webhooks/meta', [MetaWebhookController::class, 'receive']);
