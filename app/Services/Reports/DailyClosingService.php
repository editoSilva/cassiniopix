<?php

namespace App\Services\Reports;

use App\Models\DailyClosing;
use Carbon\CarbonImmutable;

/**
 * Guarda a foto financeira de cada dia encerrado. Não movimenta saldo nem paga comissões.
 */
class DailyClosingService
{
    /** Dias que o fechamento automático recupera se o agendador ficou parado */
    private const CATCH_UP_DAYS = 31;

    /** @return DailyClosing[] */
    public static function closeMissing(): array
    {
        $yesterday = CarbonImmutable::yesterday();
        $last = DailyClosing::max('date');
        $day = $last ? CarbonImmutable::parse($last)->addDay() : $yesterday;
        $day = $day->max($yesterday->subDays(self::CATCH_UP_DAYS - 1));

        $closed = [];
        for (; $day->lte($yesterday); $day = $day->addDay()) {
            $closed[] = self::close($day);
        }

        return $closed;
    }

    /** Fecha o dia ou refaz um fechamento existente */
    public static function close(CarbonImmutable $day, ?int $by = null): DailyClosing
    {
        $from = $day->startOfDay();
        $to = $day->endOfDay();
        if ($to->isFuture()) {
            throw new \DomainException('Só é possível fechar um dia que já terminou.');
        }

        $existing = DailyClosing::whereDate('date', $from)->first();
        $summary = FinanceReport::summary($from, $to);

        // O saldo dos jogadores só existe "agora": vale na virada do dia e é preservado ao refazer
        if ($existing) {
            $summary['players_balance'] = $existing->summary['players_balance'] ?? null;
        } else {
            $atTurn = $day->isYesterday() && now()->hour < 1;
            $summary['players_balance'] = $atTurn ? FinanceReport::position()['players_balance'] : null;
        }

        return DailyClosing::updateOrCreate(['date' => $from->toDateString()], [
            'summary' => $summary,
            'levels' => array_map(
                fn (array $member) => array_diff_key($member, ['games' => 1]),
                array_values(LevelReport::build($from, $to))
            ),
            'games' => FinanceReport::games($from, $to),
            'closed_by' => $by,
        ]);
    }
}
