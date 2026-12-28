<?php

namespace App\Filament\Affiliate\Widgets;

use App\Models\AffiliateHistory;
use App\Models\Deposit;
use App\Models\User;
use App\Models\Wallet;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AffiliateWidgets extends BaseWidget
{
    protected static ?int $navigationSort = -2;

    /**
     * @return array|Stat[]
     */
    protected function getCards(): array
    {
        $inviterId      = auth()->user()->id;
        $usersTotal     = User::where('inviter', $inviterId)->count();
        $depositos      = Deposit::where('status', 1)->whereIn('user_id', User::where('inviter', $inviterId)->select('id'))->sum('amount');
        $comissaoTotal  = AffiliateHistory::where('inviter', $inviterId)->sum('commission_paid');
        $mycomission    = Wallet::where('user_id', $inviterId)->sum('refer_rewards');

        return [
            Stat::make('Saldo Disponível', \Helper::amountFormatDecimal($mycomission))
                ->description('Saldo Disponível para saque')
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success'),
            Stat::make('Comissão gerada', \Helper::amountFormatDecimal($comissaoTotal))
                ->description('Revshare e CPA dos seus indicados')
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success'),
            Stat::make('Depósitos dos indicados', \Helper::amountFormatDecimal($depositos))
                ->description('Total de depósitos pagos')
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success'),
            Stat::make('Cadastros', $usersTotal)
                ->description('Usuários cadastrados com meu link')
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success'),
        ];
    }

    /**
     * @return bool
     */
    public static function canView(): bool
    {
        return auth()->user()->hasRole('afiliado');
    }
}
