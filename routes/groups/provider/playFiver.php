<?php

use App\Http\Controllers\Api\Games\GameController;
use Illuminate\Support\Facades\Route;

Route::post('/playfiver/webhook', [GameController::class, 'webhookPlayFiver']);

// Capas do catálogo: o frontend monta "/storage/" + cover, então redireciona para a imagem original
Route::get('/storage/playfiver-img/{path}', function (string $path) {
    return redirect()->away('https://imagensfivers.com/' . implode('/', array_map('rawurlencode', explode('/', $path))), 302, [
        'Cache-Control' => 'public, max-age=86400',
    ]);
})->where('path', '.*');
