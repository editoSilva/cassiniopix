<?php

namespace App\Services\Reports;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Resultado por UTM dos jogadores cadastrados no período, com tudo o que eles depositaram até agora */
class UtmReport
{
    public const GROUPS = [
        'source' => 'Origem',
        'campaign' => 'Campanha',
        'adset' => 'Conjunto de anúncios',
        'ad' => 'Anúncio',
    ];

    private const FIELDS = [
        'source' => ['utm_source', 'utm_medium'],
        'campaign' => ['utm_source', 'utm_medium', 'utm_campaign'],
        'adset' => ['utm_source', 'utm_campaign', 'utm_term'],
        'ad' => ['utm_source', 'utm_campaign', 'utm_term', 'utm_content'],
    ];

    private const LABELS = [
        'utm_source' => 'Origem',
        'utm_medium' => 'Mídia',
        'utm_campaign' => 'Campanha',
        'utm_term' => 'Conjunto / termo',
        'utm_content' => 'Anúncio / conteúdo',
    ];

    /** @return array<string, array{string, string}> chave => [rótulo, tipo] */
    public static function columns(string $group): array
    {
        $columns = [];
        foreach (self::FIELDS[$group] as $field) {
            $columns[$field] = [self::LABELS[$field], 'text'];
        }

        return $columns + [
            'signups' => ['Cadastros', 'int'],
            'depositors' => ['Depositantes', 'int'],
            'conversion' => ['Conversão', 'percent'],
            'deposits' => ['Depósitos', 'int'],
            'amount' => ['Total depositado', 'money'],
            'per_signup' => ['Por cadastro', 'money'],
        ];
    }

    /** @return array<int, array<string, mixed>> a última linha é o total */
    public static function build(CarbonInterface $from, CarbonInterface $to, string $group): array
    {
        $fields = self::FIELDS[$group];
        $paid = DB::table('deposits')->where('status', 1)->groupBy('user_id')
            ->selectRaw('user_id, COUNT(*) AS deposits, SUM(amount) AS amount');

        $rows = DB::table('users')
            ->leftJoin('user_attributions AS a', 'a.user_id', '=', 'users.id')
            ->leftJoinSub($paid, 'd', 'd.user_id', '=', 'users.id')
            ->whereBetween('users.created_at', [$from, $to])
            ->whereRaw('COALESCE(users.is_demo_agent, 0) = 0')
            ->groupBy(array_map(fn ($field) => "a.{$field}", $fields))
            ->groupByRaw('a.id IS NULL') // separa quem não tem UTM de quem veio com uma UTM incompleta
            ->select(array_map(fn ($field) => "a.{$field}", $fields))
            ->selectRaw('MAX(a.id IS NOT NULL) AS tagged, COUNT(*) AS signups, COUNT(d.user_id) AS depositors,
                COALESCE(SUM(d.deposits), 0) AS deposits, COALESCE(SUM(d.amount), 0) AS amount')
            ->orderByDesc('amount')->orderByDesc('signups')
            ->get()
            ->map(function ($row) use ($fields) {
                $row = (array) $row;
                if (!$row['tagged']) {
                    $row[$fields[0]] = 'Sem UTM';
                }

                return self::withRates($row);
            })->all();

        if (count($rows) > 1) {
            $total = [$fields[0] => 'TOTAL'];
            foreach (['signups', 'depositors', 'deposits', 'amount'] as $key) {
                $total[$key] = array_sum(array_column($rows, $key));
            }
            $rows[] = self::withRates($total);
        }

        return $rows;
    }

    private static function withRates(array $row): array
    {
        return $row + [
            'conversion' => $row['signups'] ? $row['depositors'] / $row['signups'] * 100 : 0,
            'per_signup' => $row['signups'] ? $row['amount'] / $row['signups'] : 0,
        ];
    }
}
