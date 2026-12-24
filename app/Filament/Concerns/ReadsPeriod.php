<?php

namespace App\Filament\Concerns;

use Carbon\CarbonImmutable;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/** Período do filtro do dashboard; sem filtro, o mês atual até hoje */
trait ReadsPeriod
{
    use InteractsWithPageFilters;

    /** @return array{CarbonImmutable, CarbonImmutable} */
    protected function period(): array
    {
        $start = $this->filters['startDate'] ?? null;
        $end = $this->filters['endDate'] ?? null;

        $to = $end ? CarbonImmutable::parse($end) : CarbonImmutable::now();
        $from = $start ? CarbonImmutable::parse($start) : $to->startOfMonth();

        return [$from->min($to)->startOfDay(), $to->max($from)->endOfDay()];
    }
}
