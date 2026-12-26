<?php

namespace App\Http\Controllers\Gateway;

use App\Http\Controllers\Controller;
use App\Models\IntegrationLog;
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
        $startedAt = microtime(true);
        $log = fn (int $status, ?string $message = null, array $answer = []) => IntegrationLog::record(
            'DigitoPay', 'Webhook Pix', $startedAt, $status === 200, $status, $message,
            IntegrationLog::received($request), $answer, reference: is_string($id) ? $id : null, ip: $request->ip(),
        );

        try {
            $digitoPay->handleCallback(is_string($id) ? $id : null, is_string($key) ? $key : null);
        } catch (DigitoPayException $e) {
            $log(503, $e->getMessage(), ['error' => 'Tente novamente']);
            // Não deu para confirmar agora: o erro permite que a DigitoPay reenvie o aviso
            return response()->json(['error' => 'Tente novamente'], 503);
        } catch (\Throwable $e) {
            $log(500, 'Erro interno: ' . $e->getMessage());
            throw $e;
        }

        $log(200);

        return response()->json([], 200);
    }
}
