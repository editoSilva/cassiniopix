<?php

namespace App\Filament\Concerns;

/** Colunas usadas por filament/reports/table.blade.php e pela exportação em CSV */
class ReportColumns
{
    private const TOTALS = [
        'players' => ['Jogadores', 'int'],
        'rounds' => ['Rodadas', 'int'],
        'bets' => ['Apostas', 'money'],
        'prizes' => ['Prêmios', 'money'],
        'ggr' => ['Lucro da casa', 'money'],
        'margin' => ['Margem', 'percent'],
    ];

    public static function members(): array
    {
        return [
            'name' => ['Nome', 'text'],
            'level' => ['Nível', 'text'],
            'parent' => ['Superior', 'text'],
        ] + self::TOTALS + ['commission' => ['Comissão', 'money']];
    }

    public static function games(): array
    {
        return ['game' => ['Jogo', 'text']] + self::TOTALS;
    }
}
