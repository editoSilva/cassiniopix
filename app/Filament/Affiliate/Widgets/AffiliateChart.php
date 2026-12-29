<?php

namespace App\Filament\Affiliate\Widgets;

use App\Models\Deposit;
use App\Models\User;
use Filament\Widgets\ChartWidget;

class AffiliateChart extends ChartWidget
{
    protected static ?string $heading = 'Depósitos dos indicados por mês (R$)';
    protected int | string | array $columnSpan = 'full';

    protected function getData(): array
    {
        $start = now()->startOfMonth()->subMonths(11);
        $totals = Deposit::query()->toBase()
            ->where('status', 1)
            ->whereIn('user_id', User::where('inviter', auth()->id())->select('id'))
            ->whereRaw('coalesce(paid_at, created_at) >= ?', [$start])
            ->selectRaw("date_format(coalesce(paid_at, created_at), '%m/%Y') as month, sum(amount) as total")
            ->groupBy('month')
            ->pluck('total', 'month');
        $months = collect(range(0, 11))->map(fn (int $i) => $start->copy()->addMonths($i)->format('m/Y'));

        return [
            'datasets' => [[
                'label' => 'Depósitos pagos',
                'data' => $months->map(fn (string $month) => (float) ($totals[$month] ?? 0))->all(),
            ]],
            'labels' => $months->all(),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    public static function canView(): bool
    {
        return auth()->user()->hasRole('afiliado');
    }
}
