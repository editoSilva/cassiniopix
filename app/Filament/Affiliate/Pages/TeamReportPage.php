<?php

namespace App\Filament\Affiliate\Pages;

use App\Filament\Concerns\ShowsLevelReport;
use App\Services\Reports\LevelReport;
use Filament\Pages\Page;

class TeamReportPage extends Page
{
    use ShowsLevelReport;

    protected static ?string $title = 'Jogos da minha equipe';

    protected static ?string $slug = 'jogos-da-equipe';

    protected static string $view = 'filament.reports.levels';

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('afiliado') && !empty(auth()->user()->team_level);
    }

    protected function allowedIds(): ?array
    {
        return LevelReport::teamIds(auth()->user());
    }
}
