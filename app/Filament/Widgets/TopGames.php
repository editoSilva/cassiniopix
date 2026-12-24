<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\ReadsPeriod;
use App\Filament\Concerns\ReportColumns;
use App\Services\Reports\FinanceReport;
use Filament\Widgets\Widget;

class TopGames extends Widget
{
    use ReadsPeriod;

    protected static ?int $sort = 3;

    protected static string $view = 'filament.reports.top-games';

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        return [
            'columns' => ReportColumns::games(),
            'rows' => FinanceReport::games(...[...$this->period(), 10]),
        ];
    }

    public static function canView(): bool
    {
        return auth()->user()->hasRole('admin');
    }
}
