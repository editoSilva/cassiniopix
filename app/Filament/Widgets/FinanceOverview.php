<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\ReadsPeriod;
use App\Services\Reports\FinanceReport;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class FinanceOverview extends StatsOverviewWidget
{
    use ReadsPeriod;

    protected static ?int $sort = 1;

    protected static ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        [$from, $to] = $this->period();
        $s = FinanceReport::summary($from, $to);
        $now = FinanceReport::position();
        $money = fn ($value) => \Helper::amountFormatDecimal($value);
        $sign = fn ($value) => $value < 0 ? 'danger' : 'success';

        return [
            Stat::make('Depósitos', $money($s['deposits_amount']))
                ->description("{$s['deposits_count']} pagos, média de " . $money($s['average_deposit']))->color('success'),
            Stat::make('Saques', $money($s['withdrawals_amount'] + $s['affiliate_withdrawals_amount']))
                ->description('Jogadores ' . $money($s['withdrawals_amount']) . ', afiliados ' . $money($s['affiliate_withdrawals_amount']))->color('danger'),
            Stat::make('Fluxo de caixa', $money($s['cash_flow']))
                ->description('Depósitos menos saques')->color($sign($s['cash_flow'])),
            Stat::make('Lucro nos jogos (GGR)', $money($s['ggr']))
                ->description('Margem de ' . number_format($s['margin'], 2, ',', '.') . '% sobre as apostas')->color($sign($s['ggr'])),
            Stat::make('Apostas', $money($s['bets']))
                ->description(number_format($s['rounds'], 0, ',', '.') . " rodadas de {$s['players']} jogadores")->color('info'),
            Stat::make('Prêmios', $money($s['prizes']))
                ->description('Só dinheiro real')->color('warning'),
            Stat::make('Comissões de nível', $money($s['level_commissions']))
                ->description('Chefes, Gerentes, Subs e Promotores no período')->color('warning'),
            Stat::make('Bônus de promoções', $money($s['promotion_bonus']))
                ->description('Creditados no período')->color('warning'),
            Stat::make('Novos cadastros', $s['new_users'])
                ->description("{$s['depositors']} pessoas depositaram")->color('info'),
            Stat::make('Saldo dos jogadores agora', $money($now['players_balance']))
                ->description('Mais ' . $money($now['players_bonus']) . ' em bônus')->color('gray'),
            Stat::make('Saques pendentes agora', $money($now['pending_withdrawals_amount']))
                ->description("{$now['pending_withdrawals_count']} pedidos aguardando")->color($now['pending_withdrawals_count'] ? 'danger' : 'gray'),
            Stat::make('Saldo de comissões agora', $money($now['affiliates_balance']))
                ->description('A pagar para afiliados e equipe')->color('gray'),
        ];
    }

    public static function canView(): bool
    {
        return auth()->user()->hasRole('admin');
    }
}
