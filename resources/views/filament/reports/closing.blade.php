@php($s = $closing->summary)
<div style="display: grid; gap: 1.5rem">
    @include('filament.reports.table', [
        'columns' => ['label' => ['Resumo', 'text'], 'value' => ['Valor', 'money']],
        'rows' => [
            ['label' => "Depósitos pagos ({$s['deposits_count']})", 'value' => $s['deposits_amount']],
            ['label' => "Saques de jogadores ({$s['withdrawals_count']})", 'value' => -$s['withdrawals_amount']],
            ['label' => 'Saques de afiliados', 'value' => -$s['affiliate_withdrawals_amount']],
            ['label' => 'Fluxo de caixa', 'value' => $s['cash_flow']],
            ['label' => 'Apostas (dinheiro real)', 'value' => $s['bets']],
            ['label' => 'Prêmios (dinheiro real)', 'value' => -$s['prizes']],
            ['label' => 'Lucro nos jogos (GGR)', 'value' => $s['ggr']],
            ['label' => 'Comissões de Chefe, Gerente, Sub e Promotor', 'value' => $s['level_commissions']],
            ['label' => 'Bônus de promoções', 'value' => $s['promotion_bonus']],
            ['label' => 'Saldo dos jogadores na virada do dia', 'value' => $s['players_balance'] ?? null],
        ],
    ])
    @include('filament.reports.table', ['columns' => \App\Filament\Concerns\ReportColumns::members(), 'rows' => $closing->levels, 'empty' => 'Ninguém com nível neste dia.'])
    @include('filament.reports.table', ['columns' => \App\Filament\Concerns\ReportColumns::games(), 'rows' => $closing->games, 'empty' => 'Nenhuma aposta neste dia.'])
</div>
