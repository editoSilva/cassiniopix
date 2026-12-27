<?php

namespace App\Services\Reports;

use App\Models\User;
use App\Services\Affiliates\TeamLevels;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Jogos por Chefe, Gerente, Sub e Promotor. A mesma aposta aparece em cada nível acima do jogador,
 * então os totais de níveis diferentes não devem ser somados entre si.
 */
class LevelReport
{
    /**
     * @param int[]|null $onlyIds limita às pessoas informadas
     * @return array<int, array> por id da pessoa, do maior volume para o menor
     */
    public static function build(CarbonInterface $from, CarbonInterface $to, ?array $onlyIds = null): array
    {
        $users = User::query()->get(['id', 'name', 'inviter', 'team_level', 'team_parent_id'])->keyBy('id');
        $commissions = DB::table('level_commissions')->whereBetween('created_at', [$from, $to])
            ->selectRaw('user_id, SUM(commission) total')->groupBy('user_id')->pluck('total', 'user_id');

        $members = [];
        foreach ($users as $user) {
            if ($user->team_level && ($onlyIds === null || in_array($user->id, $onlyIds, true))) {
                $members[$user->id] = [
                    'id' => $user->id,
                    'name' => $user->name,
                    'level' => TeamLevels::LEVELS[$user->team_level] ?? $user->team_level,
                    'parent' => $users->get($user->team_parent_id)?->name ?? '-',
                    'player_ids' => [],
                    'games' => [],
                    'commission' => round((float) ($commissions[$user->id] ?? 0), 2),
                ] + self::emptyTotals();
            }
        }

        $chains = [];
        $codes = [];
        foreach ($members ? FinanceReport::byPlayerAndGame($from, $to) : [] as $row) {
            $player = $users->get($row->user_id);
            if (!$player) {
                continue;
            }

            $chains[$player->id] ??= TeamLevels::chain($player, fn ($id) => $users->get($id));
            foreach ($chains[$player->id] as $member) {
                // Ninguém ganha comissão sobre o próprio jogo
                if ($member->id === $player->id || !isset($members[$member->id])) {
                    continue;
                }
                $entry = &$members[$member->id];
                $entry['player_ids'][$player->id] = true;
                $entry['games'][$row->code] ??= ['player_ids' => []] + self::emptyTotals();
                $entry['games'][$row->code]['player_ids'][$player->id] = true;
                self::add($entry, $row);
                self::add($entry['games'][$row->code], $row);
                unset($entry);
                $codes[$row->code] = true;
            }
        }

        $names = FinanceReport::gameNames(array_keys($codes));
        foreach ($members as &$member) {
            foreach ($member['games'] as $code => &$game) {
                $game = ['game' => $names[$code] ?? (string) $code] + self::finish($game);
            }
            unset($game);
            $member['games'] = self::sortByBets(array_values($member['games']));
            $member = self::finish($member);
        }
        unset($member);

        uasort($members, fn ($a, $b) => $b['bets'] <=> $a['bets']);

        return $members;
    }

    /** A pessoa e todos abaixo dela na equipe */
    public static function teamIds(User $member): array
    {
        $ids = [$member->id];
        $current = $ids;
        while ($current) {
            $current = User::whereIn('team_parent_id', $current)->whereNotNull('team_level')
                ->whereNotIn('id', $ids)->pluck('id')->all();
            $ids = array_merge($ids, $current);
        }

        return $ids;
    }

    private static function emptyTotals(): array
    {
        return ['players' => 0, 'rounds' => 0, 'bets' => 0.0, 'prizes' => 0.0, 'ggr' => 0.0, 'margin' => 0.0];
    }

    private static function add(array &$totals, object $row): void
    {
        $totals['rounds'] += (int) $row->rounds;
        $totals['bets'] += (float) $row->bets;
        $totals['prizes'] += (float) $row->prizes;
    }

    private static function finish(array $totals): array
    {
        $totals['players'] = count($totals['player_ids']);
        $totals['bets'] = round($totals['bets'], 2);
        $totals['prizes'] = round($totals['prizes'], 2);
        $totals['ggr'] = round($totals['bets'] - $totals['prizes'], 2);
        $totals['margin'] = FinanceReport::margin($totals['bets'], $totals['prizes']);
        unset($totals['player_ids']);

        return $totals;
    }

    private static function sortByBets(array $rows): array
    {
        usort($rows, fn ($a, $b) => $b['bets'] <=> $a['bets']);

        return $rows;
    }
}
