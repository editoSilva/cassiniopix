<?php

namespace App\Http\Controllers\Api\Wallet;

use App\Http\Controllers\Controller;
use App\Models\Deposit;
use App\Models\Setting;
use App\Services\Gateways\DigitoPayException;
use App\Services\Gateways\DigitoPayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class DepositController extends Controller
{
    /**
     * Gera o Pix do depósito. O frontend lê "idTransaction" e "qrcode" e, nos erros,
     * mostra cada valor do JSON.
     */
    public function submitPayment(Request $request, DigitoPayService $digitoPay)
    {
        $setting = Setting::first();

        $validator = Validator::make($request->all(), [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:' . $setting->min_deposit, 'max:' . $setting->max_deposit],
            'cpf' => ['required', 'string', 'cpf_ou_cnpj'],
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 400);
        }

        try {
            $charge = $digitoPay->createDeposit(auth('api')->user(), round((float) $request->amount, 2), $request->cpf);
        } catch (DigitoPayException $e) {
            // O detalhe técnico fica no log
            return response()->json(['error' => 'Não foi possível gerar o Pix agora. Tente novamente em instantes.'], 502);
        }

        return response()->json(['status' => true] + $charge);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $deposits = Deposit::whereUserId(auth('api')->id())->paginate();
        return response()->json(['deposits' => $deposits], 200);
    }
}
