<?php

namespace App\Http\Controllers\Api\Profile;

use App\Http\Controllers\Controller;
use App\Models\AffiliateHistory;
use App\Models\AffiliateWithdraw;
use App\Models\Deposit;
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
     * Resultados do afiliado e quem ele indicou, com os depósitos pagos e a comissão de cada um.
     */
    public function referrals()
    {
        $userId = auth('api')->id();
        $paid = Deposit::query()->where('status', 1)
            ->whereIn('user_id', User::where('inviter', $userId)->select('id'));

        $page = User::query()->toBase()
            ->where('inviter', $userId)
            ->select('id', 'name', 'created_at')
            ->selectSub(Deposit::whereColumn('user_id', 'users.id')->where('status', 1)->selectRaw('count(*)'), 'deposits_count')
            ->selectSub(Deposit::whereColumn('user_id', 'users.id')->where('status', 1)->selectRaw('coalesce(sum(amount), 0)'), 'deposits_total')
            ->selectSub(AffiliateHistory::whereColumn('user_id', 'users.id')->where('inviter', $userId)->selectRaw('coalesce(sum(commission_paid), 0)'), 'commission')
            ->orderByDesc('deposits_total')
            ->orderByDesc('id')
            ->paginate(20);

        $commissions = AffiliateHistory::where('inviter', $userId)->toBase()
            ->selectRaw('commission_type, sum(commission_paid) as paid, sum(losses_amount) as bets')
            ->groupBy('commission_type')
            ->get()
            ->keyBy('commission_type');

        $user = auth('api')->user();

        return response()->json([
            'rates' => $user->inviter_code ? $user->only(['affiliate_revenue_share', 'affiliate_cpa', 'affiliate_baseline']) : $this->defaultRates(),
            'results' => [
                'commission' => (float) $commissions->sum('paid'),
                'revshare' => (float) ($commissions['revshare']->paid ?? 0),
                'cpa' => (float) ($commissions['cpa']->paid ?? 0),
                'bets' => (float) ($commissions['revshare']->bets ?? 0),
                'today_signups' => User::where('inviter', $userId)->where('created_at', '>=', today())->count(),
                'today_deposits' => (float) (clone $paid)->whereRaw('coalesce(paid_at, created_at) >= ?', [today()])->sum('amount'),
            ],
            'total' => $page->total(),
            'depositors' => (clone $paid)->distinct()->count('user_id'),
            'deposits_total' => (float) $paid->sum('amount'),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
            'referrals' => $page->getCollection()->map(fn ($user) => [
                'id' => $user->id,
                'name' => $this->maskName((string) $user->name),
                'date' => $user->created_at ? date('d/m/Y', strtotime($user->created_at)) : null,
                'deposits_count' => (int) $user->deposits_count,
                'deposits_total' => (float) $user->deposits_total,
                'commission' => (float) $user->commission,
            ]),
        ]);
    }

    /**
     * Últimos depósitos pagos de um indicado, só se for indicado de quem pede.
     */
    public function referralDeposits(int $id)
    {
        $referral = User::where('inviter', auth('api')->id())->findOrFail($id);

        return response()->json([
            'deposits' => Deposit::query()->toBase()
                ->where('user_id', $referral->id)
                ->where('status', 1)
                ->selectRaw('amount, coalesce(paid_at, created_at) as paid')
                ->orderByDesc('paid')
                ->limit(50)
                ->get()
                ->map(fn ($deposit) => [
                    'amount' => (float) $deposit->amount,
                    'date' => date('d/m/Y H:i', strtotime($deposit->paid)),
                ]),
        ]);
    }

    /** O cadastro grava o e-mail como nome; o contato do jogador não é mostrado inteiro a quem indicou */
    private function maskName(string $name): string
    {
        if (!str_contains($name, '@')) {
            return $name;
        }
        [$local, $domain] = explode('@', $name, 2);

        return mb_substr($local, 0, mb_strlen($local) > 3 ? 3 : 1) . '***@' . $domain;
    }

    /**
     * Show the form for creating a new resource.
     */
    public function generateCode()
    {
        // Quem já tem código mantém o link e a comissão que o admin definiu
        if (!empty(auth('api')->user()->inviter_code)) {
            return response()->json(['status' => true, 'message' => trans('Successfully generated code')]);
        }

        $code = $this->gencode();

        if(!empty($code)) {
            $user = auth('api')->user();
            \DB::table('model_has_roles')->updateOrInsert(
                [
                    'role_id' => 2,
                    'model_type' => 'App\Models\User',
                    'model_id' => $user->id,
                ],
            );

            if(auth('api')->user()->update(['inviter_code' => $code] + $this->defaultRates())) {
                return response()->json(['status' => true, 'message' => trans('Successfully generated code')]);
            }

            return response()->json(['error' => ''], 400);
        }

        return response()->json(['error' => ''], 400);
    }

    /** Comissão cadastrada em Configurações > Taxas */
    private function defaultRates(): array
    {
        $setting = Setting::first();

        return [
            'affiliate_revenue_share' => $setting->revshare_percentage ?? 0,
            'affiliate_cpa' => $setting->cpa_value ?? 0,
            'affiliate_baseline' => $setting->cpa_baseline ?? 0,
        ];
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
