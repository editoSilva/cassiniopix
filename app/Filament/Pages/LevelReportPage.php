<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ShowsLevelReport;
use Filament\Pages\Page;

class LevelReportPage extends Page
{
    use ShowsLevelReport;

    protected static ?string $title = 'Jogos por nível';

    protected static ?string $slug = 'jogos-por-nivel';

    protected static string $view = 'filament.reports.levels';

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    protected function allowedIds(): ?array
    {
        return null;
    }
}
