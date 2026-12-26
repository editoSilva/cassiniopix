<?php

namespace App\Console\Commands;

use App\Models\AiDecision;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Models\WhatsappSetting;
use App\Services\Ai\PlayerAdvisor;
use App\Services\Whatsapp\EvolutionClient;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;

class WhatsappSend extends Command
{
    protected $signature = 'whatsapp:enviar';

    protected $description = 'Envia as mensagens de WhatsApp que estão na fila';

    public function handle(): int
    {
        $setting = WhatsappSetting::current();
        if (!$setting->enabled || !$setting->isConfigured()) {
            return self::SUCCESS;
        }

        // Interrompida no meio do envio: pode ter saído, então não é reenviada sozinha
        WhatsappMessage::where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))
            ->update(['status' => 'failed', 'error' => 'Envio interrompido. Confira no WhatsApp antes de reenviar.']);

        $client = new EvolutionClient($setting);
        $limit = max(1, (int) $setting->per_minute);
        // Promoção só em horário comercial; boas-vindas e depósito saem a qualquer hora e na frente
        $promotionsAllowed = now()->hour >= 9 && now()->hour < 21;

        $messages = WhatsappMessage::where('status', 'pending')
            ->when(!$promotionsAllowed, fn ($query) => $query->whereNotIn('kind', WhatsappMessage::MARKETING))
            ->orderByRaw("kind IN ('promotion', 'ai')")
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($messages as $index => $message) {
            if ($index > 0) {
                Sleep::for(intdiv(45, $limit))->seconds();
            }
            $this->send($client, $message);
        }

        return self::SUCCESS;
    }

    private function send(EvolutionClient $client, WhatsappMessage $message): void
    {
        // Só um processo consegue pegar a mensagem
        if (!WhatsappMessage::whereKey($message->id)->where('status', 'pending')->update(['status' => 'sending'])) {
            return;
        }

        // Pode ter pedido para sair depois que a promoção entrou na fila
        if ($message->kind === 'promotion'
            && !User::whereKey($message->user_id)->where('whatsapp_opt_in', true)->where('banned', 0)->exists()) {
            $message->update(['status' => 'canceled', 'error' => 'O jogador não autoriza mais promoções.']);
            return;
        }

        if ($message->kind === 'ai') {
            $decision = AiDecision::firstWhere('whatsapp_message_id', $message->id);
            $obstacle = $decision ? PlayerAdvisor::obstacle($decision) : 'A decisão da IA não existe mais.';
            if ($obstacle) {
                $message->update(['status' => 'canceled', 'error' => $obstacle]);
                return;
            }
        }

        try {
            $client->send($message->phone, $message->body, $message->image ? asset('storage/' . $message->image) : null);
            $message->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
        } catch (\Throwable $e) {
            $message->update(['status' => 'failed', 'error' => $e->getMessage()]);
        }
    }
}
