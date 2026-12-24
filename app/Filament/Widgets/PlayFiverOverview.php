<?php

namespace App\Filament\Widgets;

use App\Models\Game;
use App\Models\GamesKey;
use App\Services\Reports\FinanceReport;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Jogos por licença e consumo do limite de GGR. Mostra a situação atual, sem relação com o filtro do dashboard. */
class PlayFiverOverview extends StatsOverviewWidget
{
    // A partir deste percentual do limite, o card fica amarelo
    private const WARNING_AT = 80;

    protected static ?int $sort = 2;

    protected static ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        $keys = GamesKey::first();
        $active = Game::query()->toBase()
            ->where('distribution', 'play_fiver')
            ->where('status', 1)
            ->selectRaw('COALESCE(SUM(original = 1), 0) official, COALESCE(SUM(original = 0), 0) clones')
            ->first();

        return [
            $this->gamesStat('Jogos oficiais ativos', (int) $active->official, $keys?->originals_enabled ?? true, 'success'),
            $this->gamesStat('Jogos clones ativos', (int) $active->clones, $keys?->clones_enabled ?? true, 'warning'),
            $this->ggrStat($keys),
        ];
    }

    private function gamesStat(string $label, int $count, bool $enabled, string $color): Stat
    {
        return Stat::make($label, number_format($count, 0, ',', '.'))
            ->description('Agregador: Play Fiver. ' . ($enabled ? 'Ligados no site' : 'Desligados no site'))
            ->color($enabled ? $color : 'gray');
    }

    private function ggrStat(?GamesKey $keys): Stat
    {
        $monthly = $keys?->ggr_limit_period === 'monthly';
        $now = CarbonImmutable::now();
        $ggr = FinanceReport::aggregatorGgr($monthly ? $now->startOfMonth() : $now->startOfDay(), $now->endOfDay());
        $limit = (float) $keys?->ggr_limit;
        $money = fn ($value) => \Helper::amountFormatDecimal($value);

        $stat = Stat::make($monthly ? 'GGR Play Fiver do mês' : 'GGR Play Fiver de hoje', $money($ggr));

        if ($limit <= 0) {
            return $stat->description('Sem limite definido (menu API de jogos)')->color('gray');
        }

        if ($ggr >= $limit) {
            return $stat->description('LIMITE ATINGIDO: ' . $money($limit))
                ->descriptionIcon('heroicon-m-exclamation-triangle')
                ->color('danger');
        }

        $used = max(0, $ggr / $limit * 100);

        return $stat->description(number_format($used, 1, ',', '.') . '% do limite de ' . $money($limit))
            ->color($used >= self::WARNING_AT ? 'warning' : 'success');
    }

    public static function canView(): bool
    {
        return auth()->user()->hasRole('admin');
    }
}
