<?php

namespace App\Console\Commands;

use App\Models\MetaSetting;
use App\Models\MetaTemplate;
use App\Services\Meta\TemplateManager;
use Illuminate\Console\Command;

class MetaTemplatesSync extends Command
{
    protected $signature = 'meta:modelos';

    protected $description = 'Confere na Meta a situação dos modelos de mensagem do WhatsApp';

    public function handle(): int
    {
        $setting = MetaSetting::current();
        if (!$setting->isConfigured()) {
            return self::SUCCESS;
        }

        // Com algo em análise, confere sempre; sem nada, uma vez por hora basta
        $waiting = MetaTemplate::whereIn('status', ['PENDING', 'IN_APPEAL'])->exists();
        if (!$waiting && $setting->synced_at?->gt(now()->subHour())) {
            return self::SUCCESS;
        }

        try {
            $this->info(TemplateManager::sync() . ' modelos conferidos.');
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
