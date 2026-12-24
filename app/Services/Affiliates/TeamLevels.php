<?php

namespace App\Services\Affiliates;

use App\Models\LevelCommission;
use App\Models\LevelPayment;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;

/**
 * Níveis acima dos afiliados: Chefe > Gerente > Sub > afiliado > jogador.
 *
 * Cada nível ganha um percentual do lucro real da casa (apostas - prêmios) com os
 * jogadores da sua equipe. O valor acumula em level_commissions, podendo ficar
 * negativo, e só vai para a carteira quando o admin faz o fechamento (pay).
 * A comissão dos afiliados não passa por aqui.
 */
class TeamLevels
{
    /** Do mais baixo para o mais alto */
    public const LEVELS = [
        'sub' => 'Sub',
        'gerente' => 'Gerente',
        'chefe' => 'Chefe',
    ];

    /** Quem pode ser superior de um nível; sem nível (afiliado), qualquer um dos três */
    public static function levelsAbove(?string $level): array
    {
        return array_slice(array_keys(self::LEVELS), self::rank($level));
    }

    /**
     * @param float $houseResult lucro da casa na rodada: aposta menos prêmio
     */
    public static function record(User $player, Order $order, float $houseResult): void
    {
        // Bônus e conta de influencer não são dinheiro real
        if ($houseResult == 0 || $player->is_demo_agent || $order->type_money === 'balance_bonus') {
            return;
        }

        $setting = Setting::first();
        $percents = array_filter([
            'sub' => (float) $setting?->perc_sub,
            'gerente' => (float) $setting?->perc_gerente,
            'chefe' => (float) $setting?->perc_chefe,
        ], fn (float $percent) => $percent > 0);

        if (empty($percents)) {
            return;
        }

        foreach (self::chain($player) as $level => $member) {
            if (isset($percents[$level]) && $member->id !== $player->id) {
                self::store($member->id, $player->id, $order->id, $level, $percents[$level], $houseResult);
            }
        }
    }

    /**
     * Reembolso: desconta o valor devolvido de quem ganhou na rodada, no mesmo percentual.
     */
    public static function refund(Order $order, float $amount): void
    {
        foreach (LevelCommission::where('order_id', $order->id)->get() as $row) {
            self::store($row->user_id, $row->player_id, $order->id, $row->level, (float) $row->percent, -$amount);
        }
    }

    /**
     * Fechamento: passa o acumulado para a carteira de comissões e devolve o valor pago.
     * Saldo negativo ou menor que um centavo continua em aberto e devolve 0.
     */
    public static function pay(User $member, ?int $paidBy = null): float
    {
        return DB::transaction(function () use ($member, $paidBy) {
            $wallet = Wallet::where('user_id', $member->id)->where('active', 1)->first();
            if (empty($wallet)) {
                throw new \DomainException('Este usuário não tem carteira ativa.');
            }

            // Marcar antes de somar impede que dois cliques paguem as mesmas linhas
            $payment = LevelPayment::create(['user_id' => $member->id, 'paid_by' => $paidBy]);
            LevelCommission::where('user_id', $member->id)
                ->whereNull('payment_id')
                ->update(['payment_id' => $payment->id]);

            $total = (float) LevelCommission::where('payment_id', $payment->id)->sum('commission');
            $amount = floor(round($total * 100, 4)) / 100;

            if ($amount < 0.01) {
                LevelCommission::where('payment_id', $payment->id)->update(['payment_id' => null]);
                $payment->delete();
                return 0.0;
            }

            $payment->update(['amount' => $amount]);
            $wallet->increment('refer_rewards', $amount);

            return $amount;
        });
    }

    /**
     * Superiores do jogador, no máximo um por nível: ['sub' => User, 'gerente' => User, ...]
     *
     * @param callable|null $find busca de usuário por id, para quem já tem todos carregados
     */
    public static function chain(User $player, ?callable $find = null): array
    {
        $find ??= fn ($id) => User::find($id);

        // Sobe pelos afiliados até achar alguém da equipe ou ligado a ela
        $node = $player;
        $visited = [$player->id];
        do {
            $node = $node->inviter ? $find($node->inviter) : null;
            if (empty($node) || in_array($node->id, $visited, true)) {
                return [];
            }
            $visited[] = $node->id;
        } while (!$node->team_level && !$node->team_parent_id);

        if (!$node->team_level) {
            $node = $find($node->team_parent_id);
        }

        // Só sobe para nível maior, então um cadastro em círculo não vira loop
        $chain = [];
        $rank = 0;
        while (!empty($node) && self::rank($node->team_level) > $rank) {
            $rank = self::rank($node->team_level);
            $chain[$node->team_level] = $node;
            $node = $node->team_parent_id ? $find($node->team_parent_id) : null;
        }

        return $chain;
    }

    /** Sem nível = 0, sub = 1, gerente = 2, chefe = 3 */
    private static function rank(?string $level): int
    {
        $position = array_search($level, array_keys(self::LEVELS), true);

        return $position === false ? 0 : $position + 1;
    }

    private static function store(int $userId, int $playerId, int $orderId, string $level, float $percent, float $houseResult): void
    {
        LevelCommission::create([
            'user_id' => $userId,
            'player_id' => $playerId,
            'order_id' => $orderId,
            'level' => $level,
            'percent' => $percent,
            'house_result' => $houseResult,
            'commission' => round($houseResult * $percent / 100, 6),
        ]);
    }
}
