<?php

namespace App\Services\Ai;

use App\Models\Promotion;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\Whatsapp\WhatsappOutbox;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Situação do jogador, calculada só com dados do banco. A IA escolhe apenas entre as situações
 * encontradas aqui, e não recebe nome, telefone, e-mail nem CPF.
 */
class PlayerSignals
{
    private const DEPOSITS_IN_A_DAY = 5;

    /**
     * Motivo para não estimular o jogador, ou null. É regra fixa: não depende da IA.
     */
    public static function risk(User $user, float $lossLimit): ?string
    {
        $paid = fn (string $table, int $days) => DB::table($table)->where('user_id', $user->id)
            ->where('status', 1)->where('paid_at', '>=', now()->subDays($days));

        $net = $paid('deposits', 30)->sum('amount') - $paid('withdrawals', 30)->sum('amount');
        if ($net >= $lossLimit) {
            return 'Depositou muito mais do que sacou nos últimos 30 dias.';
        }

        $busiestDay = $paid('deposits', 7)->selectRaw('COUNT(*) quantity')
            ->groupByRaw('DATE(paid_at)')->orderByDesc('quantity')->value('quantity');

        return $busiestDay >= self::DEPOSITS_IN_A_DAY ? 'Fez muitos depósitos no mesmo dia na última semana.' : null;
    }

    /**
     * @return array{situations: string[], data: array<string, mixed>, promotion: ?Promotion}
     */
    public static function of(User $user): array
    {
        $deposits = DB::table('deposits')->where('user_id', $user->id);
        $paid = (clone $deposits)->where('status', 1)
            ->selectRaw('COUNT(*) quantity, COALESCE(AVG(amount), 0) average, MAX(paid_at) last_at')->first();
        $lastDeposit = (clone $deposits)->orderByDesc('id')->first(['status', 'created_at']);
        $lastBet = DB::table('orders')->where('user_id', $user->id)->where('refunded', 0)->max('created_at');
        $balance = (float) DB::table('wallets')->where('user_id', $user->id)->where('active', 1)
            ->sum(DB::raw('balance + balance_withdrawal'));

        // O modelo User devolve created_at sem a hora
        $registeredAt = Carbon::parse($user->getRawOriginal('created_at'));
        $daysSince = fn (?string $date) => $date ? (int) Carbon::parse($date)->diffInDays(now()) : null;
        $daysWithoutBet = $daysSince($lastBet);
        $hasPaid = $paid->quantity > 0;

        $situations = [];
        if ($lastDeposit && (int) $lastDeposit->status === 0
            && Carbon::parse($lastDeposit->created_at)->between(now()->subHours(48), now()->subHour())) {
            $situations[] = 'pix_pendente';
        }
        if (!$hasPaid && $registeredAt->lte(now()->subDay())) {
            $situations[] = 'primeiro_deposito';
        }
        if ($hasPaid && ($daysWithoutBet ?? $daysSince($paid->last_at) ?? 0) >= 7) {
            $situations[] = 'voltar';
        }
        if ($balance >= 5 && ($daysWithoutBet ?? $registeredAt->diffInDays(now())) >= 3) {
            $situations[] = 'saldo_parado';
        }
        $promotion = self::promotion($user);
        if ($promotion) {
            $situations[] = 'promocao';
        }

        return [
            'situations' => $situations,
            'data' => [
                'dias_de_cadastro' => (int) $registeredAt->diffInDays(now()),
                'depositos_pagos' => (int) $paid->quantity,
                'deposito_medio' => round((float) $paid->average, 2),
                'dias_desde_o_ultimo_deposito' => $daysSince($paid->last_at),
                'dias_sem_jogar' => $daysWithoutBet,
                'saldo' => round($balance, 2),
                'promocao_no_ar' => $promotion?->title,
            ],
            'promotion' => $promotion,
        ];
    }

    /** Promoção no ar para o público do jogador e que ele ainda não recebeu */
    private static function promotion(User $user): ?Promotion
    {
        $promotions = Promotion::where('active', true)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->orderByDesc('id')
            ->get();

        return $promotions->first(fn (Promotion $promotion) => WhatsappOutbox::recipients($promotion)->whereKey($user->id)->exists()
            && !WhatsappMessage::where('promotion_id', $promotion->id)->where('user_id', $user->id)->where('status', 'sent')->exists());
    }
}
