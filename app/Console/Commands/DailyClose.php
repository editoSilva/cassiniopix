<?php

namespace App\Console\Commands;

use App\Services\Reports\DailyClosingService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class DailyClose extends Command
{
    protected $signature = 'fechamento:diario {--data= : Fecha ou refaz um dia (AAAA-MM-DD). Sem ela, fecha os dias que faltam}';

    protected $description = 'Grava o fechamento financeiro diário da plataforma';

    public function handle(): int
    {
        try {
            $closed = $this->option('data')
                ? [DailyClosingService::close(CarbonImmutable::createFromFormat('!Y-m-d', $this->option('data')))]
                : DailyClosingService::closeMissing();
        } catch (\DomainException|\InvalidArgumentException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        foreach ($closed as $closing) {
            $this->info('Fechado: ' . $closing->date->format('d/m/Y'));
        }
        if (!$closed) {
            $this->info('Nenhum dia para fechar.');
        }

        return self::SUCCESS;
    }
}
