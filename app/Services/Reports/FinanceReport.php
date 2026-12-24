<?php

namespace App\Services\Reports;

use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Números financeiros da plataforma. Depósitos e saques contam no dia em que foram pagos.
 * Contas de influencer e rodadas reembolsadas ficam fora dos jogos.
 */
class FinanceReport
{
    // Rodadas antigas só têm "amount": nelas a aposta de uma rodada premiada não é conhecida
    private const BET = "COALESCE(orders.bet_amount, IF(orders.type = 'win', 0, orders.amount))";
    private const WIN = "COALESCE(orders.win_amount, IF(orders.type = 'win', orders.amount, 0))";
    private const REAL = "orders.type_money <> 'balance_bonus'";

    public static function summary(CarbonInterface $from, CarbonInterface $to): array
    {
        $deposits = self::paid('deposits', $from, $to);
        $withdrawals = self::paid('withdrawals', $from, $to);
        $affiliates = self::paid('affiliate_withdraws', $from, $to);

        $games = self::orders($from, $to)->selectRaw(
            'COUNT(*) rounds, COUNT(DISTINCT orders.user_id) players,'
            . ' SUM(IF(' . self::REAL . ', ' . self::BET . ', 0)) bets,'
            . ' SUM(IF(' . self::REAL . ', ' . self::WIN . ', 0)) prizes,'
            . ' SUM(IF(' . self::REAL . ', 0, ' . self::BET . ')) bonus_bets,'
            . ' SUM(IF(' . self::REAL . ', 0, ' . self::WIN . ')) bonus_prizes'
        )->first();

        $bets = (float) $games->bets;
        $prizes = (float) $games->prizes;
        $depositAmount = (float) $deposits->total;

        return [
            'deposits_count' => (int) $deposits->quantity,
            'deposits_amount' => round($depositAmount, 2),
            'depositors' => (int) $deposits->people,
            'average_deposit' => $deposits->quantity ? round($depositAmount / $deposits->quantity, 2) : 0.0,
            'withdrawals_count' => (int) $withdrawals->quantity,
            'withdrawals_amount' => round((float) $withdrawals->total, 2),
            'affiliate_withdrawals_amount' => round((float) $affiliates->total, 2),
            'cash_flow' => round($depositAmount - $withdrawals->total - $affiliates->total, 2),
            'rounds' => (int) $games->rounds,
            'players' => (int) $games->players,
            'bets' => round($bets, 2),
            'prizes' => round($prizes, 2),
            'ggr' => round($bets - $prizes, 2),
            'margin' => self::margin($bets, $prizes),
            'bonus_bets' => round((float) $games->bonus_bets, 2),
            'bonus_prizes' => round((float) $games->bonus_prizes, 2),
            'promotion_bonus' => round((float) DB::table('promotion_uses')->whereBetween('created_at', [$from, $to])->sum('bonus_amount'), 2),
            'level_commissions' => round((float) DB::table('level_commissions')->whereBetween('created_at', [$from, $to])->sum('commission'), 2),
            'new_users' => DB::table('users')->whereBetween('created_at', [$from, $to])->count(),
        ];
    }

    /**
     * GGR de tudo que passou pela PlayFiver: diferente do lucro nos jogos, inclui
     * apostas com bônus e contas de influencer, que também geram GGR no agregador.
     */
    public static function aggregatorGgr(CarbonInterface $from, CarbonInterface $to): float
    {
        return round((float) DB::table('orders')
            ->where('providers', 'play_fiver')
            ->where('refunded', 0)
            ->whereBetween('created_at', [$from, $to])
            ->sum(DB::raw(self::BET . ' - ' . self::WIN)), 2);
    }

    /** Situação neste momento, sem relação com o período */
    public static function position(): array
    {
        $wallets = DB::table('wallets')
            ->join('users', 'users.id', '=', 'wallets.user_id')
            ->where('users.is_demo_agent', 0)
            ->selectRaw('SUM(balance + balance_withdrawal) money, SUM(balance_bonus) bonus, SUM(refer_rewards) commissions')
            ->first();
        $pending = DB::table('withdrawals')->where('status', 0)->selectRaw('COUNT(*) quantity, SUM(amount) total')->first();

        return [
            'players_balance' => round((float) $wallets->money, 2),
            'players_bonus' => round((float) $wallets->bonus, 2),
            'affiliates_balance' => round((float) $wallets->commissions, 2),
            'pending_withdrawals_count' => (int) $pending->quantity,
            'pending_withdrawals_amount' => round((float) $pending->total, 2),
        ];
    }

    /** Resultado por jogo, só dinheiro real, do maior volume para o menor */
    public static function games(CarbonInterface $from, CarbonInterface $to, int $limit = 50): array
    {
        $rows = self::realOrders($from, $to)
            ->selectRaw('orders.game code, COUNT(*) rounds, COUNT(DISTINCT orders.user_id) players, SUM(' . self::BET . ') bets, SUM(' . self::WIN . ') prizes')
            ->groupBy('orders.game')
            ->orderByDesc('bets')
            ->limit($limit)
            ->get();
        $names = self::gameNames($rows->pluck('code')->all());

        return $rows->map(fn ($row) => [
            'game' => $names[$row->code] ?? $row->code,
            'players' => (int) $row->players,
            'rounds' => (int) $row->rounds,
            'bets' => round((float) $row->bets, 2),
            'prizes' => round((float) $row->prizes, 2),
            'ggr' => round($row->bets - $row->prizes, 2),
            'margin' => self::margin((float) $row->bets, (float) $row->prizes),
        ])->all();
    }

    /** Soma por jogador e jogo, só dinheiro real: base do relatório por nível */
    public static function byPlayerAndGame(CarbonInterface $from, CarbonInterface $to): iterable
    {
        return self::realOrders($from, $to)
            ->selectRaw('orders.user_id, orders.game code, COUNT(*) rounds, SUM(' . self::BET . ') bets, SUM(' . self::WIN . ') prizes')
            ->groupBy('orders.user_id', 'orders.game')
            ->get();
    }

    /** @return array<string, array{deposits: float, withdrawals: float, ggr: float}> um item por dia */
    public static function daily(CarbonInterface $from, CarbonInterface $to): array
    {
        $sum = fn (string $table) => DB::table($table)->where('status', 1)->whereBetween('paid_at', [$from, $to])
            ->selectRaw('DATE(paid_at) day, SUM(amount) total')->groupBy('day')->pluck('total', 'day');

        $deposits = $sum('deposits');
        $withdrawals = $sum('withdrawals');
        $affiliates = $sum('affiliate_withdraws');
        $ggr = self::realOrders($from, $to)
            ->selectRaw('DATE(orders.created_at) day, SUM(' . self::BET . ' - ' . self::WIN . ') total')
            ->groupBy('day')->pluck('total', 'day');

        $days = [];
        foreach (CarbonPeriod::create($from->toDateString(), $to->toDateString()) as $date) {
            $day = $date->toDateString();
            $days[$day] = [
                'deposits' => (float) ($deposits[$day] ?? 0),
                'withdrawals' => (float) ($withdrawals[$day] ?? 0) + (float) ($affiliates[$day] ?? 0),
                'ggr' => (float) ($ggr[$day] ?? 0),
            ];
        }

        return $days;
    }

    public static function gameNames(array $codes): array
    {
        return DB::table('games')->whereIn('game_code', array_map('strval', $codes))->pluck('game_name', 'game_code')->all();
    }

    public static function margin(float $bets, float $prizes): float
    {
        return $bets > 0 ? round(($bets - $prizes) / $bets * 100, 2) : 0.0;
    }

    private static function paid(string $table, CarbonInterface $from, CarbonInterface $to): object
    {
        return DB::table($table)->where('status', 1)->whereBetween('paid_at', [$from, $to])
            ->selectRaw('COUNT(*) quantity, COALESCE(SUM(amount), 0) total, COUNT(DISTINCT user_id) people')
            ->first();
    }

    private static function orders(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return DB::table('orders')
            ->join('users', 'users.id', '=', 'orders.user_id')
            ->where('users.is_demo_agent', 0)
            ->where('orders.refunded', 0)
            ->whereBetween('orders.created_at', [$from, $to]);
    }

    private static function realOrders(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return self::orders($from, $to)->whereRaw(self::REAL);
    }
}
