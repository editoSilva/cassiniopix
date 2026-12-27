<?php

namespace App\Http\Controllers\Api\Profile;

use App\Http\Controllers\Controller;
use App\Models\AffiliateHistory;
use App\Models\AffiliateWithdraw;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Setting;
use App\Models\Withdrawal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AffiliateController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $indications    = User::where('inviter', auth('api')->id())->count();
        $walletDefault  = Wallet::where('user_id', auth('api')->id())->first();

        return response()->json([
            'status'        => true,
            'code'          => auth('api')->user()->inviter_code,
            'url'           => config('app.url') . '/register?code='.auth('api')->user()->inviter_code,
            'indications'   => $indications,
            'wallet'        => $walletDefault
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function generateCode()
    {
        $code = $this->gencode();
        $setting = \Helper::getSetting();

        if(!empty($code)) {
            $user = auth('api')->user();
            \DB::table('model_has_roles')->updateOrInsert(
                [
                    'role_id' => 2,
                    'model_type' => 'App\Models\User',
                    'model_id' => $user->id,
                ],
            );

            if(auth('api')->user()->update(['inviter_code' => $code, 'affiliate_revenue_share' => $setting->revshare_percentage])) {
                return response()->json(['status' => true, 'message' => trans('Successfully generated code')]);
            }

            return response()->json(['error' => ''], 400);
        }

        return response()->json(['error' => ''], 400);
    }

    /**
     * @return null
     */
    private function gencode() {
        $code = \Helper::generateCode(10);

        $checkCode = User::where('inviter_code', $code)->first();
        if(empty($checkCode)) {
            return $code;
        }

        return $this->gencode();
    }

    /**
     * Store a newly created resource in storage.
     */
    /**
     * Pede o saque da comissão, com a carteira travada para o saldo não ser usado duas vezes.
     */
    public function makeRequest(Request $request)
    {
        $settings = Setting::first();
        $validator = Validator::make($request->all(), [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'min:' . $settings->min_withdrawal, 'max:' . $settings->max_withdrawal],
            'pix_type' => ['required', 'string', 'in:' . implode(',', Withdrawal::PIX_TYPES)],
            'pix_key' => Withdrawal::pixKeyRules($request->pix_type),
        ]);
        if ($validator->fails()) {
            return response()->json($validator->errors(), 400);
        }

        $userId = auth('api')->id();
        $amount = round((float) $request->amount, 2);
        $since = match ($settings->withdrawal_period) {
            'daily' => now()->startOfDay(),
            'weekly' => now()->startOfWeek(),
            'monthly' => now()->startOfMonth(),
            'yearly' => now()->startOfYear(),
            default => null,
        };

        return DB::transaction(function () use ($request, $settings, $userId, $amount, $since) {
            $wallet = Wallet::whereUserId($userId)->where('active', 1)->lockForUpdate()->first();

            if ($since && $settings->withdrawal_limit !== null
                && AffiliateWithdraw::where('user_id', $userId)->where('created_at', '>=', $since)->count() >= $settings->withdrawal_limit) {
                return response()->json(['message' => 'Você atingiu o limite de saques para este período'], 400);
            }
            if (!$wallet || $amount > round((float) $wallet->refer_rewards, 2)) {
                return response()->json(['message' => trans('Commission withdrawal error')], 400);
            }

            $wallet->decrement('refer_rewards', $amount);
            AffiliateWithdraw::create([
                'user_id' => $userId,
                'amount' => $amount,
                'pix_key' => $request->pix_key,
                'pix_type' => $request->pix_type,
                'currency' => 'BRL',
                'symbol' => 'R$',
            ]);

            return response()->json(['message' => trans('Commission withdrawal successfully carried out')], 200);
        });
    }
}
