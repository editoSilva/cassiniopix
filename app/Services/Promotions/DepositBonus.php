<?php

namespace App\Services\Promotions;

use App\Models\Promotion;
use App\Models\PromotionUse;
use App\Models\Transaction;
use App\Models\Wallet;

class DepositBonus
{
    /**
     * Credita o bônus da melhor promoção válida para o depósito. Deve rodar dentro da transação
     * que credita o depósito, com a carteira travada: é o que faz valer o limite por jogador.
     */
    public static function apply(Transaction $transaction, Wallet $wallet): float
    {
        // Recusou bônus neste depósito
        if ($transaction->accept_bonus !== null && !(int) $transaction->accept_bonus) {
            return 0.0;
        }

        $price = (float) $transaction->price;
        // Vale a promoção que estava no ar quando o jogador gerou o Pix
        $at = $transaction->created_at;

        $best = null;
        $bestBonus = 0.0;
        $promotions = Promotion::where('active', true)
            ->where('bonus_percent', '>', 0)
            ->where('min_deposit', '<=', $price)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', $at))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', $at))
            ->get();

        foreach ($promotions as $promotion) {
            $bonus = min(round($price * $promotion->bonus_percent / 100, 2), (float) $promotion->max_bonus);
            if ($bonus > $bestBonus
                && $promotion->uses()->where('user_id', $transaction->user_id)->count() < $promotion->max_uses_per_user) {
                $best = $promotion;
                $bestBonus = $bonus;
            }
        }

        if (!$best) {
            return 0.0;
        }

        PromotionUse::create([
            'promotion_id' => $best->id,
            'user_id' => $transaction->user_id,
            'transaction_id' => $transaction->id,
            'deposit_amount' => $price,
            'bonus_amount' => $bestBonus,
        ]);
        $wallet->increment('balance_bonus', $bestBonus);
        // Soma ao rollover que o jogador ainda deve, em vez de substituir
        $wallet->increment('balance_bonus_rollover', round($bestBonus * $best->rollover, 2));

        return $bestBonus;
    }
}
