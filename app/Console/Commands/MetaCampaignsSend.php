<?php

namespace App\Console\Commands;

use App\Models\MetaCampaign;
use App\Models\MetaMessage;
use App\Services\Meta\CampaignSender;
use Illuminate\Console\Command;

class MetaCampaignsSend extends Command
{
    protected $signature = 'meta:enviar';

    protected $description = 'Envia um lote do disparo de WhatsApp oficial que está na vez';

    public function handle(): int
    {
        // Interrompida no meio do envio: pode ter saído, então não é reenviada sozinha
        MetaMessage::where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))
            ->update(['status' => 'failed', 'error' => 'Envio interrompido. A mensagem pode ter saído.']);

        // Mesmo horário das promoções
        if (now()->hour < 9 || now()->hour >= 21) {
            return self::SUCCESS;
        }

        $campaign = MetaCampaign::where('status', 'running')->orderBy('id')->first();
        if ($campaign) {
            $this->info(CampaignSender::run($campaign) . ' mensagens aceitas pela Meta.');
        }

        return self::SUCCESS;
    }
}
