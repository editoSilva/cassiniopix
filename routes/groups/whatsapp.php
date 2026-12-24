<?php

use App\Http\Controllers\WhatsappWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('webhooks/whatsapp/{token}', WhatsappWebhookController::class)->name('whatsapp.webhook');
