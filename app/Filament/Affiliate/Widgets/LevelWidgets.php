<?php

namespace App\Filament\Affiliate\Widgets;

use App\Services\Affiliates\TeamLevels;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class LevelWidgets extends BaseWidget
{
    protected function getStats(): array
    {
        $user = auth()->user();
        $open = $user->levelCommissions()->whereNull('payment_id')->sum('commission');
        $paid = $user->levelPayments()->sum('amount');

        return [
            Stat::make('Meu nível', TeamLevels::LEVELS[$user->team_level] ?? $user->team_level)
                ->description('Superior: ' . ($user->teamParent?->name ?? 'nenhum')),
            Stat::make('Comissão do nível em aberto', \Helper::amountFormatDecimal($open))
                ->description('Entra no seu saldo no próximo fechamento')
                ->color($open < 0 ? 'danger' : 'success'),
            Stat::make('Comissão do nível já fechada', \Helper::amountFormatDecimal($paid))
                ->description('Total que já entrou no seu saldo'),
        ];
    }

    public static function canView(): bool
    {
        return !empty(auth()->user()->team_level);
    }
}
