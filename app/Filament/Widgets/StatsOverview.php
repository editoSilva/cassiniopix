<?php

namespace App\Filament\Widgets;

use App\Models\User;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

/** Quantas vezes os jogadores depositaram, desde o início. O financeiro fica em FinanceOverview. */
class StatsOverview extends BaseWidget
{
    protected static ?int $sort = 4;

    protected static ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $perUser = DB::table('deposits')->where('status', 1)->selectRaw('user_id, COUNT(*) quantity')->groupBy('user_id');
        $counts = DB::query()->fromSub($perUser, 'd')
            ->selectRaw('SUM(quantity = 1) one, SUM(quantity = 2) two, SUM(quantity = 3) three, SUM(quantity = 4) four, SUM(quantity >= 5) more')
            ->first();

        $stats = [Stat::make('Total de usuários', User::count())->description('Desde o início')->color('info')];
        foreach (['one' => '1 vez', 'two' => '2 vezes', 'three' => '3 vezes', 'four' => '4 vezes', 'more' => '5 vezes ou mais'] as $key => $label) {
            $stats[] = Stat::make("Depositaram {$label}", (int) $counts->$key)->description('Desde o início')->color('primary');
        }

        return $stats;
    }

    public static function canView(): bool
    {
        return auth()->user()->hasRole('admin');
    }
}
