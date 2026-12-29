<?php

namespace App\Http\Controllers;

use App\Models\MetaSetting;
use App\Models\MetaTemplate;
use App\Models\WhatsappOptOut;
use App\Services\Meta\CampaignSender;
use App\Services\Meta\TemplateManager;
use App\Services\Whatsapp\WhatsappOutbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Avisos da Meta: análise dos modelos, entrega das mensagens e respostas de quem quer sair */
class MetaWebhookController extends Controller
{
    /** Conferência do endereço. O PHP troca os pontos de "hub.mode" por "_". */
    public function verify(Request $request): Response
    {
        $token = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');
        abort_unless($request->query('hub_mode') === 'subscribe' && is_string($token) && is_string($challenge)
            && hash_equals(MetaSetting::current()->verify_token, $token), 403);

        MetaSetting::current()->update(['webhook_at' => now()]);

        return response($challenge, 200, ['Content-Type' => 'text/plain']);
    }

    public function receive(Request $request): JsonResponse
    {
        $setting = MetaSetting::current();
        $signature = (string) $request->header('X-Hub-Signature-256');
        abort_unless($setting->app_secret
            && hash_equals('sha256=' . hash_hmac('sha256', $request->getContent(), $setting->app_secret), $signature), 403);

        foreach ((array) $request->input('entry') as $entry) {
            // O mesmo app pode atender outras contas
            if ((string) data_get($entry, 'id') !== $setting->waba_id) {
                continue;
            }
            $setting->update(['last_event_at' => now()]);

            foreach ((array) data_get($entry, 'changes') as $change) {
                if (data_get($change, 'field') === 'messages') {
                    $this->messages((array) data_get($change, 'value'));
                    continue;
                }
                $event = data_get($change, 'value.event');
                $template = data_get($change, 'field') === 'message_template_status_update' && is_string($event)
                    ? MetaTemplate::firstWhere('meta_id', (string) data_get($change, 'value.message_template_id'))
                    : null;
                if ($template) {
                    $reason = data_get($change, 'value.reason');
                    TemplateManager::changeStatus($template, mb_substr($event, 0, 30), is_string($reason) ? $reason : null);
                }
            }
        }

        return response()->json([]);
    }

    private function messages(array $value): void
    {
        foreach ((array) ($value['statuses'] ?? []) as $item) {
            $id = data_get($item, 'id');
            $status = data_get($item, 'status');
            if (is_string($id) && is_string($status)) {
                $detail = data_get($item, 'errors.0.error_data.details') ?? data_get($item, 'errors.0.title');
                CampaignSender::track($id, $status, (int) data_get($item, 'errors.0.code'), is_string($detail) ? $detail : null);
            }
        }

        foreach ((array) ($value['messages'] ?? []) as $item) {
            $text = data_get($item, 'text.body') ?? data_get($item, 'button.text') ?? data_get($item, 'interactive.button_reply.title');
            $phone = data_get($item, 'from');
            $optIn = match (is_string($text) ? mb_strtoupper(trim($text, " \t\r\n.!")) : null) {
                'PROMO' => true,
                'SAIR', 'PARAR', 'STOP', 'CANCELAR', 'DESCADASTRAR', 'NÃO QUERO RECEBER' => false,
                default => null,
            };
            if ($optIn === null || !is_string($phone)) {
                continue;
            }

            WhatsappOptOut::set($phone, !$optIn);
            foreach (WhatsappOutbox::usersByPhone($phone) as $user) {
                if ((bool) $user->whatsapp_opt_in !== $optIn) {
                    $user->update(['whatsapp_opt_in' => $optIn]);
                }
            }
        }
    }
}
