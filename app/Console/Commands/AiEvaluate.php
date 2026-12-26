<?php

namespace App\Console\Commands;

use App\Models\AiSetting;
use App\Models\WhatsappSetting;
use App\Services\Ai\PlayerAdvisor;
use Illuminate\Console\Command;

class AiEvaluate extends Command
{
    protected $signature = 'ia:avaliar {--max=15 : Quantos jogadores avaliar nesta rodada}';

    protected $description = 'Avalia com a OpenAI quais jogadores devem receber uma mensagem';

    public function handle(PlayerAdvisor $advisor): int
    {
        if (!AiSetting::current()->enabled || !WhatsappSetting::current()->enabled) {
            return self::SUCCESS;
        }

        try {
            $this->info($advisor->run((int) $this->option('max')) . ' jogadores avaliados');
        } catch (\Throwable $e) {
            report($e);
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
