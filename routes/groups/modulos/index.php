<?php

use App\Http\Controllers\Modulos\ModuloController;
use Illuminate\Support\Facades\Route;

Route::prefix('modulos')->name('modulos.')->group(function () {
    Route::prefix('api')->middleware('throttle:120,1')->group(function () {
        Route::post('reiniciar', [ModuloController::class, 'reset']);
        Route::post('bingo/jogar', [ModuloController::class, 'bingo']);
        Route::post('bicho/jogar', [ModuloController::class, 'bicho']);
        Route::post('apostas/{id}/simular', [ModuloController::class, 'settle'])->whereUuid('id');
        Route::post('{module}/apostas', [ModuloController::class, 'bet'])->whereIn('module', ['esportes', 'vaquejada']);
        Route::get('{module}', [ModuloController::class, 'data']);
    });
    Route::get('{module}', [ModuloController::class, 'show'])->name('show');
});

// A página de esportes do front antigo dá lugar ao módulo
if (in_array('esportes', config('betting.enabled'), true)) {
    Route::redirect('sports', '/modulos/esportes');
}
