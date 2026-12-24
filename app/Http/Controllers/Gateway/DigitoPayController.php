<?php

namespace App\Http\Controllers\Gateway;

use App\Http\Controllers\Controller;
use App\Services\Gateways\DigitoPayException;
use App\Services\Gateways\DigitoPayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DigitoPayController extends Controller
{
    public function callback(Request $request, DigitoPayService $digitoPay): JsonResponse
    {
        $id = $request->input('id');
        $key = $request->input('idempotencyKey');

        try {
            $digitoPay->handleCallback(is_string($id) ? $id : null, is_string($key) ? $key : null);
        } catch (DigitoPayException $e) {
            // Não deu para confirmar agora: o erro permite que a DigitoPay reenvie o aviso
            return response()->json(['error' => 'Tente novamente'], 503);
        }

        return response()->json([], 200);
    }
}
