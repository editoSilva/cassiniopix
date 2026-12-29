<?php

namespace App\Services\Affiliates;

use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use App\Helpers\Core as Helper;
use Illuminate\Support\Facades\DB;

/** Tudo que uma conta precisa para trabalhar como afiliado, quando é o admin que cadastra */
class AffiliateAccount
{
    /**
     * Libera o painel /affiliate e garante código de indicação e carteira.
     * Pode ser chamado de novo: o que já existe não muda.
     */
    public static function activate(User $user): void
    {
        // Admin fica sem a função "afiliado" para continuar vendo todos os saques no /affiliate
        if (!$user->hasRole(['admin', 'afiliado'])) {
            DB::table('model_has_roles')->updateOrInsert([
                'role_id' => 2,
                'model_type' => User::class,
                'model_id' => $user->id,
            ]);
            $user->unsetRelation('roles');
        }

        if (empty($user->inviter_code)) {
            $user->update(['inviter_code' => self::newCode()]);
        }

        self::ensureWallet($user);
    }

    public static function ensureWallet(User $user): void
    {
        if (Wallet::where('user_id', $user->id)->exists()) {
            return;
        }

        $setting = Setting::first();
        Wallet::create([
            'user_id' => $user->id,
            'currency' => $setting->currency_code,
            'symbol' => $setting->prefix,
            'balance_bonus' => 0,
            'active' => 1,
        ]);
    }

    public static function link(User $user): ?string
    {
        return $user->inviter_code ? url('/register?code=' . $user->inviter_code) : null;
    }

    private static function newCode(): string
    {
        do {
            $code = Helper::generateCode(10);
        } while (User::where('inviter_code', $code)->exists());

        return $code;
    }
}
