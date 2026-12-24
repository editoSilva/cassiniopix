<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\ReadsPeriod;
use App\Services\Reports\FinanceReport;
use Carbon\Carbon;
use Filament\Widgets\ChartWidget;

class CashFlowChart extends ChartWidget
{
    use ReadsPeriod;

    protected static ?int $sort = 2;

    protected static ?string $heading = 'Depósitos, saques e lucro nos jogos por dia';

    protected static ?string $maxHeight = '320px';

    protected static ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected function getData(): array
    {
        $days = FinanceReport::daily(...$this->period());
        $line = fn (string $key, string $label, string $color) => [
            'label' => $label,
            'data' => array_column($days, $key),
            'borderColor' => $color,
            'backgroundColor' => $color,
        ];

        return [
            'datasets' => [
                $line('deposits', 'Depósitos', '#059669'),
                $line('withdrawals', 'Saques', '#dc2626'),
                $line('ggr', 'Lucro nos jogos', '#2563eb'),
            ],
            'labels' => array_map(fn ($day) => Carbon::parse($day)->format('d/m'), array_keys($days)),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    public static function canView(): bool
    {
        return auth()->user()->hasRole('admin');
    }
}
