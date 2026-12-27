<?php

namespace App\Http\Controllers\Api\Profile;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Withdrawal;
use App\Notifications\NewWithdrawalNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class WalletController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $wallet = Wallet::whereUserId(auth('api')->id())->where('active', 1)->first();
        return response()->json(['wallet' => $wallet], 200);
    }

    /**
     * @return \Illuminate\Http\JsonResponse
     */
    public function myWallet()
    {
        $wallets = Wallet::whereUserId(auth('api')->id())->get();
        return response()->json(['wallets' => $wallets], 200);
    }

    /**
     * Troca a carteira ativa, sempre entre as do próprio jogador.
     */
    public function setWalletActive($id)
    {
        return DB::transaction(function () use ($id) {
            $wallets = Wallet::whereUserId(auth('api')->id())->lockForUpdate()->get();
            $wallet = $wallets->firstWhere('id', (int) $id);
            if (!$wallet) {
                return response()->json(['error' => 'Carteira não encontrada'], 404);
            }

            Wallet::whereKey($wallets->modelKeys())->update(['active' => 0]);
            $wallet->update(['active' => 1]);

            return response()->json(['wallet' => $wallet], 200);
        });
    }

    /**
     * Pede um saque. O saldo é conferido e debitado com a carteira travada:
     * pedidos simultâneos não conseguem sacar o mesmo dinheiro duas vezes.
     */
    public function requestWithdrawal(Request $request)
    {
        $setting = Setting::first();
        $user = auth('api')->user();

        $rules = [
            'type' => ['required', 'string', 'in:pix,bank'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'min:' . $setting->min_withdrawal, 'max:' . $setting->max_withdrawal],
            'accept_terms' => ['required', 'accepted'],
        ];
        if ($request->type === 'bank') {
            $rules['bank_info'] = ['required', 'max:2000'];
        } else {
            $rules['pix_type'] = ['required', 'string', 'in:' . implode(',', Withdrawal::PIX_TYPES)];
            $rules['pix_key'] = Withdrawal::pixKeyRules($request->pix_type);
        }

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json($validator->errors(), 400);
        }

        $amount = round((float) $request->amount, 2);
        $error = DB::transaction(function () use ($request, $setting, $user, $amount) {
            $wallet = Wallet::whereUserId($user->id)->where('active', 1)->lockForUpdate()->first();

            if ($error = $this->withdrawalLimitError($setting, $user->id)) {
                return $error;
            }
            if (!$wallet || $amount > round((float) $wallet->balance_withdrawal, 2)) {
                return 'Você não tem saldo suficiente';
            }

            $wallet->decrement('balance_withdrawal', $amount);
            Withdrawal::create([
                'user_id' => $user->id,
                'amount' => $amount,
                'type' => $request->type,
                'currency' => $wallet->currency,
                'symbol' => $wallet->symbol,
                'status' => 0,
            ] + ($request->type === 'pix'
                ? ['pix_key' => $request->pix_key, 'pix_type' => $request->pix_type]
                : ['bank_info' => $request->bank_info]));

            return null;
        });
        if ($error) {
            return response()->json(['error' => $error], 400);
        }

        // O saque já foi gravado: um erro de aviso não pode aparecer como falha para o jogador
        try {
            foreach (User::where('role_id', 0)->get() as $admin) {
                $admin->notify(new NewWithdrawalNotification($user->name, $amount));
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json(['status' => true, 'message' => 'Saque realizado com sucesso'], 200);
    }

    private function withdrawalLimitError(Setting $setting, int $userId): ?string
    {
        $since = match ($setting->withdrawal_period) {
            'daily' => now()->startOfDay(),
            'weekly' => now()->startOfWeek(),
            'monthly' => now()->startOfMonth(),
            'yearly' => now()->startOfYear(),
            default => null,
        };
        if (!$since || empty($setting->withdrawal_limit)
            || Withdrawal::where('user_id', $userId)->where('created_at', '>=', $since)->count() < $setting->withdrawal_limit) {
            return null;
        }

        return trans("You have already reached the {$setting->withdrawal_period} withdrawal limit");
    }
}
